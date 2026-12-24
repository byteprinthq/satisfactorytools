<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Models\Server;

/** How the server is, and the first set-up: trust its certificate, claim it or sign in. */
final class OverviewController
{
    use Guards;

    /** A password of the game. The game's own limits are written nowhere; line breaks and hidden signs never pass. */
    private const string PASSWORD = '/^[^\x00-\x1F\x7F\p{Cf}]{6,100}$/u';

    private const string NAME = '/^(?!\s)[^\x00-\x1F\x7F\p{Cf}]{1,64}(?<!\s)$/u';

    public function show(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view');
        $power = $this->power($server);
        $link = Link::of($server);
        $port = $server->allocation?->port;
        $out = ['power' => $power, 'port' => $port, 'warnings' => $this->ports($server), 'game' => null];
        if ($server->allocation === null) {
            return new JsonResponse(['state' => 'no_port'] + $out);
        }
        // Nothing answers a server that is off; do not keep people waiting for a time-out.
        if ($power === 'offline') {
            return new JsonResponse(['state' => 'off', 'linked' => $link !== null] + $out);
        }

        try {
            return new JsonResponse($this->talk($server, $link) + $out);
        } catch (Refused $no) {
            $word = $no->getMessage();
            if ($word === 'cert_changed') {
                return new JsonResponse(['state' => 'changed', 'cert' => $this->certificate($server)] + $out);
            }
            if (in_array($word, ['unreachable', 'slow'], true)) {
                return new JsonResponse(['state' => 'unreachable', 'linked' => $link !== null] + $out);
            }
            throw $no;
        }
    }

    /** @return array<string, mixed> */
    private function talk(Server $server, ?Link $link): array
    {
        if ($link === null) {
            $cert = $this->certificate($server);

            return $cert === null ? ['state' => 'unreachable', 'linked' => false] : ['state' => 'untrusted', 'cert' => $cert];
        }
        $api = new Api($server, $link);
        if ($link->token !== null) {
            try {
                return ['state' => 'ready'] + $this->game($server, $api);
            } catch (Refused $no) {
                // The server was reset or its password changed in the game: what we stored is worth nothing now.
                if (! in_array($no->getMessage(), ['not_signed_in', 'wrong_password', 'server_not_claimed'], true)) {
                    throw $no;
                }
                $link->update(['token' => null, 'password' => null]);
            }
        }

        return ['state' => $this->claimed($api) ? 'signin' : 'unclaimed'];
    }

    private function claimed(Api $api): bool
    {
        try {
            $api->ask('PasswordlessLogin', ['MinimumPrivilegeLevel' => 'InitialAdmin']);
        } catch (Refused $no) {
            if ($no->getMessage() === 'passwordless_login_not_possible') {
                return true;
            }
            throw $no;
        }

        return false;
    }

    /** @return array<string, mixed> */
    private function game(Server $server, Api $api): array
    {
        $said = Data::get($api->call('QueryServerState'), 'serverGameState', []);
        $options = $api->call('GetServerOptions');
        $pending = array_filter((array) Data::get($options, 'pendingServerOptions', []), 'is_scalar');
        $running = (bool) Data::get($said, 'isGameRunning', false);
        $rate = (float) Data::get($said, 'averageTickRate', 0);
        $open = Cache::remember("satfx:open:{$server->id}:{$api->link->pin}", 600, function () use ($api): string {
            try {
                $api->ask('PasswordlessLogin', ['MinimumPrivilegeLevel' => 'Client']);

                return 'yes';
            } catch (Refused $no) {
                return $no->getMessage() === 'passwordless_login_not_possible' ? 'no' : 'unknown';
            }
        });
        // "/Script/...'/Game/.../GP_Project_Assembly_Phase_2.GP_Project_Assembly_Phase_2'" says 2.
        $phase = preg_match('/Phase_(\d+)/', Data::text($said, 'gamePhase'), $m) === 1 ? (int) $m[1] : null;
        $warnings = $this->ports($server);
        $running || $warnings[] = ['word' => 'no_session', 'level' => 'warn'];
        // The game itself calls a server slow at ten ticks a second or fewer.
        $running && $rate > 0 && $rate <= 10 && $warnings[] = ['word' => 'slow', 'level' => 'warn'];
        $pending !== [] && $warnings[] = ['word' => 'pending', 'level' => 'note'];
        $open === 'yes' && $warnings[] = ['word' => 'open', 'level' => 'note'];

        return ['warnings' => $warnings, 'open' => $open, 'game' => [
            'session' => $running ? Data::text($said, 'activeSessionName') : '',
            'running' => $running,
            'paused' => (bool) Data::get($said, 'isGamePaused', false),
            'players' => (int) Data::get($said, 'numConnectedPlayers', 0),
            'limit' => (int) Data::get($said, 'playerLimit', 0),
            'tier' => (int) Data::get($said, 'techTier', 0),
            'phase' => $phase,
            'rate' => round($rate, 1),
            'seconds' => (int) Data::get($said, 'totalGameDuration', 0),
            'autoload' => Data::text($said, 'autoLoadSessionName'),
        ]];
    }

    /** @return list<array{word: string, level: string, about?: array<string, int>}> */
    private function ports(Server $server): array
    {
        $game = $server->allocation?->port;
        if ($game === null) {
            return [];
        }
        $variable = $server->variables()->where('env_variable', 'RELIABLE_PORT')->first();
        $reliable = (int) ($variable->server_value ?? $variable->default_value ?? 8888);
        if ($reliable === $game) {
            return [['word' => 'same_port', 'level' => 'bad', 'about' => ['port' => $reliable]]];
        }

        return $server->allocations()->where('port', $reliable)->exists() ? [] : [['word' => 'reliable_port', 'level' => 'bad', 'about' => ['port' => $reliable]]];
    }

    /** @return array{pin: string, shown: string, said: string}|null */
    private function certificate(Server $server): ?array
    {
        $cert = Cert::look($server);

        return $cert === null ? null : ['pin' => $cert['pin'], 'shown' => 'SHA256:'.$cert['print'], 'said' => Cert::said($server, $cert['print'])];
    }

    public function trust(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'connect');
        $pin = (string) $request->validate(['pin' => ['required', 'string', 'max:64']])['pin'];

        return $this->alone($server, function () use ($request, $server, $pin): JsonResponse {
            $cert = Cert::look($server) ?? throw new Refused('unreachable', 409, ['port' => (int) $server->allocation?->port]);
            // What the person saw and what answers now must be the same.
            throw_unless(hash_equals($cert['pin'], $pin), new Refused('cert_changed'));
            // The first trust is the set-up; a later one is worth a word to the owner.
            $again = Link::of($server) !== null;
            // A new key is a new server as far as secrets go: nothing stored is ever sent to it.
            Link::query()->updateOrCreate(['server_id' => $server->id], ['pin' => $pin, 'token' => null, 'password' => null, 'trusted_by' => $request->user()->username, 'owner_id' => $server->owner_id]);
            $this->log($server, 'trust');
            $again && Tell::about($request->user(), $server, 'server_trusted');

            return new JsonResponse(['ok' => true]);
        });
    }

    public function claim(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'connect');
        $sent = $request->validate([
            'name' => ['required', 'string', 'regex:'.self::NAME],
            'password' => ['required', 'string', 'regex:'.self::PASSWORD],
            'player' => ['nullable', 'string', 'regex:'.self::PASSWORD, 'different:password'],
        ]);

        return $this->alone($server, function () use ($server, $sent): JsonResponse {
            $api = $this->api($server);
            $first = Data::get($api->ask('PasswordlessLogin', ['MinimumPrivilegeLevel' => 'InitialAdmin']), 'authenticationToken');
            throw_unless(is_string($first), new Refused('odd'));
            $token = Data::get($api->ask('ClaimServer', ['ServerName' => $sent['name'], 'AdminPassword' => $sent['password']], $first), 'authenticationToken');
            // Claimed now. The password is kept even when no token came back, so that the panel can sign in.
            $api->link->fill(['password' => $sent['password'], 'token' => is_string($token) ? $token : null])->save();
            is_string($token) || $api->signIn($sent['password']);
            $this->log($server, 'claim', ['name' => $sent['name']]);
            $player = true;
            if (($sent['player'] ?? '') !== '') {
                try {
                    $api->call('SetClientPassword', ['Password' => $sent['player']]);
                } catch (Refused) {
                    $player = false;
                }
            }

            return new JsonResponse(['ok' => true, 'player' => $player]);
        });
    }

    public function signIn(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'connect');
        $password = (string) $request->validate(['password' => ['required', 'string', 'max:100']])['password'];

        return $this->alone($server, function () use ($server, $password): JsonResponse {
            $this->api($server)->signIn($password);
            $this->log($server, 'signin');

            return new JsonResponse(['ok' => true]);
        });
    }

    public function forget(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'connect');

        return $this->alone($server, function () use ($server): JsonResponse {
            Link::query()->where('server_id', $server->id)->delete();
            $this->log($server, 'forget');

            return new JsonResponse(['ok' => true]);
        });
    }

    public function rename(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'connect');
        $name = (string) $request->validate(['name' => ['required', 'string', 'regex:'.self::NAME]])['name'];

        return $this->alone($server, function () use ($server, $name): JsonResponse {
            $this->api($server)->call('RenameServer', ['ServerName' => $name]);
            $this->log($server, 'rename', ['name' => $name]);

            return new JsonResponse(['ok' => true]);
        });
    }

    public function playerPassword(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'connect');
        // Empty takes the password away. The panel does not keep it.
        $password = (string) ($request->validate(['password' => ['present', 'nullable', 'string', 'regex:'.self::PASSWORD]])['password'] ?? '');

        return $this->alone($server, function () use ($server, $password): JsonResponse {
            $api = $this->api($server);
            $api->call('SetClientPassword', ['Password' => $password]);
            Cache::forget("satfx:open:{$server->id}:{$api->link->pin}");
            $this->log($server, $password === '' ? 'open' : 'player_password');

            return new JsonResponse(['ok' => true]);
        });
    }
}
