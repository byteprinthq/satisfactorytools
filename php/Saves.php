<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;

/** The saves as the game lists them, and the copies the panel takes before something is lost. */
final readonly class Saves
{
    /** Saves of one session that can be deleted in one go: each needs its copy first. */
    public const int AT_ONCE = 40;

    /** Safety saves of one game that stay on the game server. */
    public const int SAFETY = 5;

    public function __construct(private Server $server, private Api $api) {}

    /** @return list<array{name: string, saves: list<array<string, mixed>>}> newest first */
    public function sessions(): array
    {
        $sessions = [];
        foreach ((array) Data::get($this->api->call('EnumerateSessions'), 'sessions', []) as $session) {
            $saves = [];
            foreach ((array) Data::get($session, 'saveHeaders', []) as $header) {
                $name = Data::text($header, 'saveName');
                $name !== '' && $saves[] = [
                    'name' => $name,
                    'at' => Data::time(Data::get($header, 'saveDateTime')),
                    'played' => (int) Data::get($header, 'playDurationSeconds', 0),
                    'creative' => (bool) Data::get($header, 'isCreativeModeEnabled', false),
                    'modded' => (bool) Data::get($header, 'isModdedSave', false),
                    'edited' => (bool) Data::get($header, 'isEditedSave', false),
                    'build' => (int) Data::get($header, 'buildVersion', 0),
                ];
            }
            usort($saves, static fn (array $a, array $b): int => strcmp((string) $b['at'], (string) $a['at']));
            $title = Data::text($session, 'sessionName');
            $title !== '' && $sessions[] = ['name' => $title, 'saves' => $saves];
        }
        usort($sessions, static fn (array $a, array $b): int => strcmp((string) ($b['saves'][0]['at'] ?? ''), (string) ($a['saves'][0]['at'] ?? '')));

        return $sessions;
    }

    /** @return array<string, mixed>|null the save of that name, with its session */
    public function find(string $name): ?array
    {
        foreach ($this->sessions() as $session) {
            foreach ($session['saves'] as $save) {
                if (strcasecmp($save['name'], $name) === 0) {
                    return $save + ['session' => $session['name']];
                }
            }
        }

        return null;
    }

    /** @return array{session: string, running: bool, autoload: string, players: int} */
    public function now(): array
    {
        $said = Data::get($this->api->call('QueryServerState'), 'serverGameState', []);
        $running = (bool) Data::get($said, 'isGameRunning', false);

        return ['session' => $running ? Data::text($said, 'activeSessionName') : '', 'running' => $running,
            'autoload' => Data::text($said, 'autoLoadSessionName'), 'players' => (int) Data::get($said, 'numConnectedPlayers', 0)];
    }

    /** Saves the running game under this name and makes sure the server lists it afterwards. */
    public function write(string $name): void
    {
        $before = $this->find($name);
        $this->api->call('SaveGame', ['SaveName' => $name], 60);
        // The game may change a name to fit the file system, so "anything new or newer" is not asked; the name we gave is.
        for ($try = 0; $try < 6; $try++) {
            $after = $this->find($name);
            if ($after !== null && ($before === null || $after['at'] !== $before['at'] || $try > 1)) {
                return;
            }
            usleep(500_000);
        }
        throw new Refused('save_game_failed', 409, ['said' => $name]);
    }

    /**
     * A new save beside the others, before the running game is left. Null: no game runs, nothing to lose.
     *
     * @param  list<string>  $spare  saves that the tidying of older safety saves must leave
     */
    public function safety(string $why, array $spare = []): ?string
    {
        $now = $this->now();
        if (! $now['running']) {
            return null;
        }
        $name = mb_substr($now['session'], 0, 60).'_'.$why.'_'.now()->format('Ymd-His');
        $name = (string) preg_replace('/[^\p{L}\p{M}\p{N} _.-]+/u', '_', $name);
        try {
            $this->write($name);
        } catch (Refused $no) {
            throw new Refused('no_safety', 409, ['said' => $no->getMessage()]);
        }
        $this->tidySafety($now['session'], [...$spare, $name]);

        return $name;
    }

    /**
     * The safety saves the panel itself made in this game would pile up on the game server: the newest stay.
     *
     * @param  list<string>  $spare
     */
    private function tidySafety(string $session, array $spare): void
    {
        try {
            $ours = [];
            foreach ($this->sessions() as $one) {
                foreach ($one['name'] === $session ? $one['saves'] : [] as $save) {
                    // Only names exactly as safety() writes them.
                    preg_match('/_before-(?:load|new-game|upload|creative)_(\d{8}-\d{6})$/D', $save['name'], $m) === 1 && $ours[$save['name']] = $m[1];
                }
            }
            arsort($ours);
            foreach (array_slice(array_keys($ours), self::SAFETY) as $old) {
                if (! in_array((string) $old, $spare, true) && Deadline::remaining() > 30) {
                    $this->api->call('DeleteSaveFile', ['SaveName' => (string) $old]);
                }
            }
        } catch (Refused) {
            // Tidying never stands in the way of what the person asked for.
        }
    }

    /**
     * Fetches a save into the panel's own storage. Nothing is deleted or replaced before this has worked. The number and the size of
     * the copies hold at once: older ones make room; when there is none to make, it is refused.
     *
     * @param  list<int>  $mine  copies of the same change, which must all stay; the new one is added
     */
    public function keep(string $name, string $session, string $reason, string $by, array &$mine = [], ?string $at = null): Copy
    {
        [$number, $bytes] = self::quota();
        $held = (int) Copy::of($this->server)->whereKey($mine)->sum('size');
        $full = new Refused('copies_full', 409, ['limit' => intdiv($bytes, 1024 * 1024), 'count' => $number]);
        throw_if(count($mine) + 1 > $number || $held >= $bytes, $full);
        $biggest = (int) Copy::of($this->server)->max('size');
        $room = Space::room(Copy::folder($this->server->id), $biggest);
        // Room for one more, going by the biggest so far. The newest stays until the new one is really here.
        $this->evict($number - 1, $bytes - $biggest, $mine);
        $most = min($room, $bytes - $held);
        $copy = Copy::query()->create(['server_id' => $this->server->id, 'owner_id' => $this->server->owner_id, 'save_name' => $name, 'session' => $session, 'size' => 0,
            'reason' => $reason, 'user_name' => $by, 'save_at' => $at]);
        try {
            $this->api->call('DownloadSaveGame', ['SaveName' => $name], 180, $copy->path(), null, $most);
            clearstatcache();
            $size = (int) @filesize($copy->path());
            throw_if($size < 8, new Refused('odd'));
            $copy->update(['size' => $size]);
        } catch (\Throwable $problem) {
            $copy->remove();
            if ($problem instanceof Refused && $problem->getMessage() === 'too_large' && $most < Space::LARGEST) {
                throw $most === $room ? new Refused('panel_full') : $full;
            }
            throw $problem;
        }
        $mine[] = $copy->id;
        $this->evict($number, $bytes, $mine);

        return $copy;
    }

    /** @return array{0: int, 1: int} how many copies one server may have, and how many bytes */
    private static function quota(): array
    {
        $settings = Extensions::settings('satisfactorytools');

        return [max(1, (int) $settings->get('copies', 40)), (int) $settings->get('copies_mb', 2000) * 1024 * 1024];
    }

    /**
     * Takes the oldest copies until both limits are met. The newest one and those of the running change always stay.
     *
     * @param  list<int>  $mine
     */
    private function evict(int $number, int $bytes, array $mine = []): void
    {
        $copies = Copy::of($this->server)->orderByDesc('id')->get();
        $count = $copies->count();
        $total = (int) $copies->sum('size');
        foreach ($copies->slice(1)->reverse() as $copy) {
            if ($count <= $number && $total <= $bytes) {
                return;
            }
            if (! in_array($copy->id, $mine, true)) {
                $count--;
                $total -= $copy->size;
                $copy->remove();
            }
        }
    }

    /** Old copies go: by age, number and size. The newest of the owner always stays. */
    public function tidy(): void
    {
        $days = (int) Extensions::settings('satisfactorytools')->get('days', 30);
        $newest = Copy::of($this->server)->max('id');
        foreach (Copy::query()->where('server_id', $this->server->id)->where('created_at', '<', now()->subDays($days))->get() as $copy) {
            $copy->id === (int) $newest || $copy->remove();
        }
        $this->evict(...self::quota());
    }
}
