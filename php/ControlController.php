<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Server;
use Throwable;

/** Restart with a save before it, console commands, and which mods lie on the server. */
final class ControlController
{
    use Guards;

    public function restart(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'restart', 'control.restart');
        $force = $request->boolean('force');

        return $this->alone($server, function () use ($server, $force): JsonResponse {
            $saved = null;
            if ($this->power($server) !== 'offline') {
                try {
                    $saves = new Saves($server, $this->api($server));
                    $now = $saves->now();
                    if ($now['running']) {
                        // One save for this, written over each time.
                        $name = (string) preg_replace('/[^\p{L}\p{M}\p{N} _.-]+/u', '_', mb_substr($now['session'], 0, 70)).'_before-restart';
                        $saves->write($name);
                        $saved = $name;
                    }
                } catch (Refused $no) {
                    // Without a save only when the person says so again.
                    throw_unless($force, new Refused('no_save', 409, ['said' => $no->getMessage()]));
                }
            }
            Daemon::server($server)->power('restart');
            $this->log($server, 'restart', ['name' => (string) $saved]);

            return new JsonResponse(['ok' => true, 'saved' => $saved]);
        });
    }

    public function command(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'console', 'control.console');
        throw_unless(Allowed::limit($server, 'console', true), new Refused('closed', 403));
        $command = trim((string) $request->validate(['command' => ['required', 'string', 'max:300', 'regex:/^[^\x00-\x1F\x7F\p{Cf}]+$/u']])['command']);
        // A token made here would outlive the person's rights on this panel, and the insecure switch opens the API to all.
        // "|" puts a second command behind the first, past every check of the first word.
        throw_if(preg_match('/\||APIToken|AllowInsecureLocalAccess|^\s*FG\.DedicatedServer\./i', $command) === 1, new Refused('command_closed', 422));
        preg_match('/^(quit|stop|exit)\b/i', $command) === 1 && abort_unless($request->user()->can('control.stop', $server), 403);
        $answer = $this->api($server)->call('RunCommand', ['Command' => $command], 20);
        $this->log($server, 'command', ['name' => $command]);

        return new JsonResponse(['result' => mb_substr(Data::text($answer, 'commandResult'), 0, 20000), 'ok' => (bool) Data::get($answer, 'returnValue', true)]);
    }

    /** Read only: what lies in FactoryGame/Mods. Installing is the job of the game's mod manager. */
    public function mods(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'view', 'file.read', 'file.read-content');
        $mods = [];
        try {
            $files = Daemon::server($server)->files();
            $has = fn (string $in, string $name): bool => collect(Listing::of($server, $in))->contains(fn (array $one): bool => $one['name'] === $name && ! $one['file'] && ! $one['symlink']);
            // Asking for a folder that is not there writes an error into the node's log, so step by step.
            if ($has('/', 'FactoryGame') && $has('/FactoryGame', 'Mods')) {
                foreach (Listing::of($server, '/FactoryGame/Mods') as $folder) {
                    $name = $folder['name'];
                    if ($folder['file'] || $folder['symlink'] || preg_match('/^[A-Za-z0-9_\-]{1,80}$/D', $name) !== 1 || count($mods) >= 100) {
                        continue;
                    }
                    $about = [];
                    try {
                        foreach (Listing::of($server, "/FactoryGame/Mods/$name") as $file) {
                            if ($file['name'] === "$name.uplugin" && $file['size'] <= 200_000) {
                                $about = (array) json_decode($files->getContent("/FactoryGame/Mods/$name/$name.uplugin", 200_000), true, 16);
                            }
                        }
                    } catch (Throwable) {
                        // One mod that cannot be read keeps its folder name and hides nothing else.
                    }
                    // Somebody else's file: only words are taken from it.
                    $word = static fn (string $key): string => is_string($about[$key] ?? null) ? trim($about[$key]) : '';
                    $mods[] = ['ref' => $name, 'name' => mb_substr($word('FriendlyName') ?: $name, 0, 80), 'version' => mb_substr($word('SemVersion') ?: $word('VersionName'), 0, 30)];
                }
            }
        } catch (Refused $no) {
            throw $no;
        } catch (Throwable) {
            throw new Refused('node');
        }
        usort($mods, static fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return new JsonResponse(['mods' => $mods]);
    }

    public function here(Request $request, Server $server): JsonResponse
    {
        abort_unless($request->user()->can('ext.satisfactorytools.view', $server), 403);

        return new JsonResponse(['fits' => self::fits($server), 'console' => (bool) Allowed::limit($server, 'console', true)]);
    }
}
