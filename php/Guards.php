<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Pterodactyl\Facades\Activity;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\Server;
use Throwable;

/** What every route needs: is this our game, may this person do it, and a line in the activity log. */
trait Guards
{
    public static function fits(Server $server): bool
    {
        $eggs = array_filter((array) Extensions::settings('satisfactorytools')->get('eggs', []));
        $egg = $server->egg;
        if ($eggs !== []) {
            return in_array($egg->name, $eggs, true);
        }

        return str_contains($server->startup.' '.$egg->startup, 'FactoryServer')
            // Features and tags of an egg are not always plain lists of words.
            || stripos($egg->name.' '.json_encode([$egg->features, $egg->tags]), 'satisfactory') !== false;
    }

    /** The rights of ours are named short, those of the panel in full. */
    private function may(Request $request, Server $server, string $ours, string ...$panel): void
    {
        foreach (["ext.satisfactorytools.$ours", ...$panel] as $right) {
            abort_unless($request->user()->can($right, $server), 403);
        }
        throw_unless(self::fits($server), new Refused('game', 404));
    }

    private function api(Server $server): Api
    {
        return new Api($server, Link::of($server) ?? throw new Refused('not_signed_in'));
    }

    private function power(Server $server): string
    {
        try {
            $state = ((array) json_decode((string) json_encode(Daemon::server($server)->details()), true))['state'] ?? '';
        } catch (Throwable) {
            return 'unknown';
        }

        return is_string($state) && $state !== '' ? $state : 'unknown';
    }

    /** Two changes to the same server at once would undo each other. */
    private function alone(Server $server, callable $work): mixed
    {
        try {
            // The lock lives longer than any change may take (Deadline::BUDGET), so it never runs out under one.
            return Cache::lock('satfx:'.$server->id, 280)->block(3, static function () use ($work): mixed {
                Deadline::start();
                try {
                    return $work();
                } finally {
                    Deadline::stop();
                }
            });
        } catch (LockTimeoutException) {
            throw new Refused('busy', 423);
        }
    }

    /** @param array<string, mixed> $about */
    private function log(Server $server, string $what, array $about = []): void
    {
        Activity::event("server:satisfactorytools.$what")->subject($server)->property($about + ['name' => ''])->log();
    }
}
