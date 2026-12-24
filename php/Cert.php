<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/**
 * The server makes its own certificate, which no authority can vouch for. So a person trusts its key once, and from then on the panel
 * talks only to a server that holds that key.
 */
final class Cert
{
    /**
     * Looks at the certificate without sending anything.
     *
     * @return array{pin: string, print: string}|null null: nothing answers there
     */
    public static function look(Server $server): ?array
    {
        [$host, $port] = Api::address($server);
        $context = stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false]]);
        $line = @stream_socket_client('ssl://'.(str_contains($host, ':') ? "[$host]" : $host).":$port", $code, $problem, 4, STREAM_CLIENT_CONNECT, $context);
        if ($line === false) {
            return null;
        }
        $peer = stream_context_get_params($line)['options']['ssl']['peer_certificate'] ?? null;
        fclose($line);
        $key = $peer ? openssl_pkey_get_public($peer) : false;
        $pem = $key ? (openssl_pkey_get_details($key)['key'] ?? '') : '';
        if ($pem === '') {
            return null;
        }
        $der = base64_decode((string) preg_replace('/-----[^-]+-----|\s/', '', $pem));

        // "pin" is what curl compares; "print" is what the game writes into its console as "SHA256:...".
        return ['pin' => base64_encode(hash('sha256', $der, true)), 'print' => base64_encode(hash('sha256', $pem, true))];
    }

    /**
     * What the server itself wrote about its certificate. "same" or "other" is proof; "unsaid" means its lines are gone.
     */
    public static function said(Server $server, string $print): string
    {
        $text = '';
        try {
            $text = implode("\n", array_map(strval(...), Daemon::server($server)->logs(100)));
        } catch (Throwable) {
        }
        try {
            foreach (Listing::of($server, '/FactoryGame/Saved/Logs') as $file) {
                if ($file['name'] === 'FactoryGame.log' && $file['size'] <= 8_000_000) {
                    $text = Daemon::server($server)->files()->getContent('/FactoryGame/Saved/Logs/FactoryGame.log', 8_000_000)."\n".$text;
                }
            }
        } catch (Throwable) {
        }
        // Only the game's own line, from its first character: what people write in the chat ends up in the same log, behind other words.
        // The last one counts: a new certificate is announced again.
        $text = (string) preg_replace('/\x1B\[[0-9;]*m|\r/', '', $text);
        preg_match_all('/^(?:\[[^\]\n]*\])*LogServer: Warning: SHA256:([A-Za-z0-9+\/]{43}=)[ \t]*$/m', $text, $found);

        return $found[1] === [] ? 'unsaid' : (hash_equals((string) end($found[1]), $print) ? 'same' : 'other');
    }
}
