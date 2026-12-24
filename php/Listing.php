<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use JsonException;
use Pterodactyl\Models\Server;
use Pterodactyl\Services\Daemon\DaemonConnection;

/**
 * What stands in a folder a person can fill. The panel's own reading checks every entry with its validator and dies with 20,000 files at 128 MB,
 * so the node is asked directly, and only the fields needed here are taken.
 */
final class Listing
{
    public const int MOST = 50_000;

    public const int BYTES = 24 * 1024 * 1024;

    /** @return list<array{name: string, size: int, file: bool, symlink: bool}> */
    public static function of(Server $server, string $folder): array
    {
        $answer = DaemonConnection::forNode($server->node)->request('GET', "/api/servers/$server->uuid/files/list-directory", ['query' => ['directory' => '/'.ltrim($folder, '/')]]);
        $body = trim($answer->body());
        unset($answer);
        // A quote inside a name is escaped, so this counts entries and nothing else.
        throw_if(strlen($body) > self::BYTES || substr_count($body, '"name":') > self::MOST, new Refused('crowded'));
        if ($body === 'null') {
            return [];
        }
        throw_unless(str_starts_with($body, '[') && str_ends_with($body, ']'), new JsonException('The node did not return a list of files.'));
        $end = strlen($body) - 1;
        $all = [];
        for ($at = 1; $at < $end; $at = $next + 1) {
            // About 64 KB at once, up to a place between two entries. A name that ends with "},{" looks like one too, but what is cut there
            // cannot be read, so the next place is taken.
            $next = $at + 65536;
            do {
                $next = $next < $end ? strpos($body, '},{"', $next) : false;
                $next = $next === false ? $end : $next + 1;
                $piece = json_decode('['.substr($body, $at, $next - $at).']', true, 16);
            } while ($piece === null && $next < $end);
            throw_if($piece === null, new JsonException('The node did not return a list of files.'));
            foreach ($piece as $one) {
                if (is_array($one) && is_string($one['name'] ?? null) && $one['name'] !== '') {
                    $all[] = ['name' => $one['name'], 'size' => is_int($one['size'] ?? null) ? $one['size'] : 0, 'file' => ($one['file'] ?? null) === true, 'symlink' => ($one['symlink'] ?? null) === true];
                }
            }
        }

        return $all;
    }
}
