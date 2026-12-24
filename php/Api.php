<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use CURLFile;
use CURLStringFile;
use Pterodactyl\Models\Server;

/**
 * The HTTPS API of the game's dedicated server, on its own game port. The address is the server's own allocation, never one
 * a person typed. Every request is tied to the key the person trusted (curl's pinning), so nothing goes to another server.
 */
final class Api
{
    private const int ANSWER = 4_000_000;

    public function __construct(private readonly Server $server, public readonly Link $link) {}

    /** @return array{0: string, 1: int} */
    public static function address(Server $server): array
    {
        $allocation = $server->allocation ?? throw new Refused('no_port');
        // "Every address" and the address of the node's own machine mean nothing from the panel: the node's name does.
        $host = preg_match('/^(0\.0\.0\.0|::|::1|127\.)/', $allocation->ip) === 1 ? $server->node->fqdn : $allocation->ip;

        return [$host, (int) $allocation->port];
    }

    /**
     * A call that needs the admin. Signs in again with the stored password when the server no longer takes the token.
     *
     * @param  array<string, mixed>  $data
     * @return array<mixed>
     */
    public function call(string $function, array $data = [], int $seconds = 12, ?string $into = null, ?string $upload = null, int $max = Space::LARGEST): array
    {
        $token = $this->link->token ?? throw new Refused('not_signed_in');
        [$status, $answer] = $this->send($function, $data, $token, $seconds, $into, $upload, $max);
        if (($status === 401 || $status === 403) && $this->link->password !== null) {
            $this->signIn($this->link->password);
            [$status, $answer] = $this->send($function, $data, (string) $this->link->token, $seconds, $into, $upload, $max);
        }
        if ($status === 401 || $status === 403) {
            $this->link->update(['token' => null]);
            throw new Refused('not_signed_in');
        }

        return self::data($status, $answer);
    }

    /**
     * Without being signed in, or with a token given.
     *
     * @param  array<string, mixed>  $data
     * @return array<mixed>
     */
    public function ask(string $function, array $data = [], ?string $token = null): array
    {
        return self::data(...$this->send($function, $data, $token, 8));
    }

    public function signIn(string $password): void
    {
        $token = Data::get($this->ask('PasswordLogin', ['MinimumPrivilegeLevel' => 'Administrator', 'Password' => $password]), 'authenticationToken');
        throw_unless(is_string($token) && $token !== '', new Refused('odd'));
        $this->link->fill(['token' => $token, 'password' => $password])->save();
    }

    /** @return array<mixed> */
    private static function data(int $status, mixed $answer): array
    {
        $word = Data::get($answer, 'errorCode');
        if (is_string($word) && $word !== '') {
            $known = ['wrong_password', 'server_claimed', 'server_not_claimed', 'password_in_use', 'save_game_failed', 'save_game_load_failed', 'invalid_save_game', 'unsupported_save_game',
                'file_save_failed', 'delete_save_file_failed', 'delete_save_session_failed', 'session_not_found', 'file_not_found', 'enumerate_sessions_failed', 'passwordless_login_not_possible'];
            throw new Refused(in_array($word, $known, true) ? $word : 'game_said', 409, ['said' => mb_substr(preg_replace('/[^\P{C}]+/u', ' ', Data::text($answer, 'errorMessage', $word)) ?? $word, 0, 200)]);
        }
        throw_unless($status >= 200 && $status < 300, new Refused('game_said', 409, ['said' => "HTTP $status"]));
        $data = Data::get($answer, 'data', []);

        return is_array($data) ? $data : [];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  string|null  $into  a file that takes the answer when it is a save and not words
     * @param  string|null  $upload  a save file to send
     * @return array{0: int, 1: mixed}
     */
    private function send(string $function, array $data, ?string $token, int $seconds, ?string $into = null, ?string $upload = null, int $max = Space::LARGEST): array
    {
        [$host, $port] = self::address($this->server);
        $body = (string) json_encode(['function' => $function, 'data' => $data === [] ? (object) [] : $data], JSON_UNESCAPED_SLASHES);
        $headers = $token === null ? [] : ["Authorization: Bearer $token"];
        $post = $body;
        if ($upload !== null) {
            $post = ['_charset_' => 'utf-8', 'data' => new CURLStringFile($body, 'data.json', 'application/json'), 'saveGameFile' => new CURLFile($upload, 'application/octet-stream', 'save.sav')];
        } else {
            $headers[] = 'Content-Type: application/json';
        }
        $curl = curl_init('https://'.(str_contains($host, ':') ? "[$host]" : $host).":$port/api/v1");
        $text = '';
        $large = false;
        $file = $into === null ? null : fopen($into, 'wb');
        $isFile = false;
        curl_setopt_array($curl, [
            CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_HTTPHEADER => [...$headers, 'Expect:'],
            CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROXY => '', CURLOPT_PROTOCOLS_STR => 'https',
            CURLOPT_CONNECTTIMEOUT => 4, CURLOPT_TIMEOUT => Deadline::left($seconds),
            // No authority signs this certificate. Instead the key must be the very one the person trusted; curl checks that
            // during the handshake, before anything is sent, also with the two checks below off.
            CURLOPT_SSL_VERIFYPEER => false, CURLOPT_SSL_VERIFYHOST => 0, CURLOPT_PINNEDPUBLICKEY => 'sha256//'.$this->link->pin,
            CURLOPT_HEADERFUNCTION => static function ($curl, string $line) use (&$isFile): int {
                $isFile = $isFile || stripos($line, 'Content-Disposition:') === 0;

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($curl, string $piece) use (&$text, &$large, &$isFile, $file, $max): int {
                if ($file !== null && $isFile) {
                    $large = ftell($file) + strlen($piece) > $max;

                    return $large ? 0 : (int) fwrite($file, $piece);
                }
                $text .= $piece;
                $large = strlen($text) > self::ANSWER;

                return $large ? 0 : strlen($piece);
            },
        ]);
        curl_exec($curl);
        $error = curl_errno($curl);
        $status = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        $file !== null && fclose($file);
        throw_if($error === CURLE_SSL_PINNEDPUBKEYNOTMATCH, new Refused('cert_changed'));
        throw_if($large, new Refused('too_large'));
        throw_if($error === CURLE_OPERATION_TIMEDOUT, new Refused('slow'));
        throw_if($error !== 0, new Refused('unreachable', 409, ['port' => $port]));
        throw_if($into !== null && ! $isFile && $status === 200 && ! str_contains($text, 'errorCode'), new Refused('odd'));

        return [$status, $text === '' ? [] : json_decode($text, true, 64)];
    }
}
