<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;

/** What the owner of a server should hear about through Zrzur when somebody else did it. Without Zrzur Bot nothing happens. */
final class Tell
{
    public static function about(User $actor, Server $server, string $kind, string $what = ''): void
    {
        // Never in the way of what was asked for.
        rescue(static function () use ($actor, $server, $kind, $what): void {
            $words = ['who' => $actor->username, 'server' => $server->name, 'what' => $what];
            $url = url("/server/{$server->uuidShort}/satisfactorytools");
            Zrzur::event($kind, $server, $words, $url);
            $owner = $server->user;
            if ($owner !== null && $owner->id !== $actor->id) {
                Zrzur::person($owner, $kind, $words, $url);
            }
        });
    }
}
