<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class SavesController
{
    use Guards;

    /** The four starting areas by the names the game takes; empty: the game picks one. */
    private const array STARTS = ['', 'Grass Fields', 'Rocky Desert', 'Northern Forest', 'Dune Desert'];

    private const string MAP = '/Game/FactoryGame/Map/GameLevel01/Persistent_Level';

    public function index(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $saves = $this->saves($server);

        return new JsonResponse($saves->now() + [
            'sessions' => $saves->sessions(),
            'copies' => Copy::of($server)->orderByDesc('id')->limit(100)->get()->map->shown()->all(),
            'upload_mb' => $this->uploadLimit($server),
            'starts' => self::STARTS,
        ]);
    }

    private function saves(Server $server): Saves
    {
        return new Saves($server, $this->api($server));
    }

    private function uploadLimit(Server $server): int
    {
        $of = static function (string $key): int {
            $text = trim((string) ini_get($key));
            $n = (int) $text;

            return match (strtoupper(substr($text, -1))) { 'G' => $n * 1024, 'M' => $n, 'K' => intdiv($n, 1024), default => intdiv($n, 1048576) };
        };
        $limit = (int) Allowed::limit($server, 'upload', 0);

        return min(array_filter([$of('upload_max_filesize'), $of('post_max_size'), $limit]) ?: [100]);
    }

    private function name(Request $request, string $key = 'name'): string
    {
        return (string) $request->validate([$key => ['required', 'string', 'regex:'.Data::NAME]])[$key];
    }

    public function store(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $name = $this->name($request);
        $replace = $request->boolean('replace');

        return $this->alone($server, function () use ($request, $server, $name, $replace): JsonResponse {
            $saves = $this->saves($server);
            throw_unless($saves->now()['running'], new Refused('no_game'));
            $there = $saves->find($name);
            if ($there !== null) {
                throw_unless($replace, new Refused('exists', 409, ['name' => $there['name']]));
                $saves->keep($there['name'], $there['session'], 'replaced', $request->user()->username);
            }
            $saves->write($name);
            $saves->tidy();
            $this->log($server, 'save', ['name' => $name]);

            return new JsonResponse(['ok' => true]);
        });
    }

    public function load(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $name = $this->name($request);

        return $this->alone($server, function () use ($request, $server, $name): JsonResponse {
            $saves = $this->saves($server);
            $save = $saves->find($name) ?? throw new Refused('file_not_found', 404);
            $safety = $saves->safety('before-load', [$save['name']]);
            $this->api($server)->call('LoadGame', ['SaveName' => $save['name'], 'EnableAdvancedGameSettings' => $save['creative']], 60);
            $this->log($server, 'load', ['name' => $save['name']]);
            $safety === null || Tell::about($request->user(), $server, 'game_replaced', $save['name']);

            return new JsonResponse(['ok' => true, 'safety' => $safety]);
        });
    }

    public function create(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $session = $this->name($request, 'session');
        $sent = $request->validate(['start' => ['present', 'nullable', 'string', 'in:'.implode(',', self::STARTS)], 'skip' => ['required', 'boolean']]);

        return $this->alone($server, function () use ($request, $server, $session, $sent): JsonResponse {
            $saves = $this->saves($server);
            // The same name would share its autosaves with the old session and overwrite them.
            foreach ($saves->sessions() as $old) {
                throw_if(strcasecmp($old['name'], $session) === 0, new Refused('session_exists', 409, ['name' => $old['name']]));
            }
            $safety = $saves->safety('before-new-game');
            $this->api($server)->call('CreateNewGame', ['NewGameData' => [
                'SessionName' => $session, 'MapName' => self::MAP, 'StartingLocation' => (string) $sent['start'], 'bSkipOnboarding' => (bool) $sent['skip'],
                'AdvancedGameSettings' => (object) [], 'GameModeSettings' => (object) [], 'CustomOptionsOnlyForModding' => (object) [],
            ]], 60);
            $this->log($server, 'new', ['name' => $session]);
            $safety === null || Tell::about($request->user(), $server, 'game_replaced', $session);

            return new JsonResponse(['ok' => true, 'safety' => $safety]);
        });
    }

    public function delete(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $name = $this->name($request);

        return $this->alone($server, function () use ($request, $server, $name): JsonResponse {
            $saves = $this->saves($server);
            $save = $saves->find($name) ?? throw new Refused('file_not_found', 404);
            $copy = $saves->keep($save['name'], $save['session'], 'deleted', $request->user()->username);
            $this->api($server)->call('DeleteSaveFile', ['SaveName' => $save['name']]);
            $saves->tidy();
            $this->log($server, 'delete', ['name' => $save['name']]);

            return new JsonResponse(['ok' => true, 'copy' => $copy->id]);
        });
    }

    public function deleteSession(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $name = $this->name($request, 'session');

        return $this->alone($server, function () use ($request, $server, $name): JsonResponse {
            $saves = $this->saves($server);
            $session = collect($saves->sessions())->first(fn (array $one): bool => $one['name'] === $name) ?? throw new Refused('session_not_found', 404);
            // The game would write it again at the next autosave.
            throw_if($saves->now()['session'] === $name, new Refused('session_runs'));
            $most = min(Saves::AT_ONCE, (int) \Pterodactyl\Facades\Extensions::settings('satisfactorytools')->get('copies', 40));
            throw_if(count($session['saves']) > $most, new Refused('too_many', 409, ['limit' => $most]));
            // A deletion that ran out of time goes on here: what was copied then is not fetched again.
            $mine = $todo = [];
            foreach ($session['saves'] as $save) {
                $had = Copy::of($server)->where(['session' => $name, 'save_name' => $save['name'], 'save_at' => $save['at'], 'reason' => 'deleted'])->whereNotNull('save_at')->latest('id')->first();
                if ($had !== null && is_file($had->path())) {
                    $mine[] = $had->id;
                } else {
                    $todo[] = $save;
                }
            }
            $longest = 0.0;
            foreach ($todo as $save) {
                $unfinished = new Refused('unfinished', 409, ['done' => count($mine), 'all' => count($session['saves'])]);
                // Stop while there is still time to answer, and to delete the session after the last copy.
                throw_if(Deadline::remaining() < max(5.0, $longest * 1.5), $unfinished);
                $from = microtime(true);
                try {
                    $saves->keep($save['name'], $name, 'deleted', $request->user()->username, $mine, $save['at']);
                } catch (Refused $no) {
                    throw $no->getMessage() === 'slow' && $mine !== [] ? $unfinished : $no;
                }
                $longest = max($longest, microtime(true) - $from);
            }
            $this->api($server)->call('DeleteSaveSession', ['SessionName' => $name]);
            $saves->tidy();
            $this->log($server, 'delete_session', ['name' => $name]);
            Tell::about($request->user(), $server, 'session_deleted', $name);

            return new JsonResponse(['ok' => true, 'copies' => count($session['saves'])]);
        });
    }

    public function autoload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $name = $this->name($request, 'session');

        return $this->alone($server, function () use ($server, $name): JsonResponse {
            $this->api($server)->call('SetAutoLoadSessionName', ['SessionName' => $name]);
            $this->log($server, 'autoload', ['name' => $name]);

            return new JsonResponse(['ok' => true]);
        });
    }

    public function download(Request $request, Server $server): BinaryFileResponse
    {
        $this->may($request, $server, 'saves');
        $name = $this->name($request);

        // One at a time, on the panel's disk and only as far as there is room: a save can be a gigabyte.
        return $this->alone($server, function () use ($server, $name): BinaryFileResponse {
            $api = $this->api($server);
            $folder = Copy::folder($server->id);
            $room = Space::room($folder);
            // Left behind by a request that was cut off.
            foreach (glob("$folder/get*") ?: [] as $old) {
                filemtime($old) < time() - 3600 && @unlink($old);
            }
            $file = (string) tempnam($folder, 'get');
            try {
                $api->call('DownloadSaveGame', ['SaveName' => $name], 240, $file, null, $room);
            } catch (\Throwable $problem) {
                @unlink($file);
                throw $problem instanceof Refused && $problem->getMessage() === 'too_large' && $room < Space::LARGEST ? new Refused('panel_full') : $problem;
            }
            $this->log($server, 'download', ['name' => $name]);

            return response()->download($file, "$name.sav", ['Content-Type' => 'application/octet-stream'])->deleteFileAfterSend();
        });
    }

    public function upload(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'saves');
        $limit = $this->uploadLimit($server);
        $request->validate(['file' => ['required', 'file', 'max:'.($limit * 1024)]]);
        $name = $this->name($request);
        $load = $request->boolean('load');
        $replace = $request->boolean('replace');
        $file = $request->file('file');
        // A save begins with the number of its header version, a small one. Anything else is some other file.
        $start = (string) file_get_contents($file->getRealPath(), false, null, 0, 4);
        $version = strlen($start) === 4 ? unpack('V', $start)[1] : 0;
        throw_unless($version > 0 && $version < 200, new Refused('invalid_save_game', 422));

        return $this->alone($server, function () use ($request, $server, $name, $load, $replace, $file): JsonResponse {
            $saves = $this->saves($server);
            $there = $saves->find($name);
            if ($there !== null) {
                throw_unless($replace, new Refused('exists', 409, ['name' => $there['name']]));
                $saves->keep($there['name'], $there['session'], 'replaced', $request->user()->username);
            }
            $safety = $load ? $saves->safety('before-upload') : null;
            $this->api($server)->call('UploadSaveGame', ['SaveName' => $name, 'LoadSaveGame' => $load, 'EnableAdvancedGameSettings' => false], 240, null, $file->getRealPath());
            $saves->tidy();
            $this->log($server, 'upload', ['name' => $name]);
            $safety === null || Tell::about($request->user(), $server, 'game_replaced', $name);

            return new JsonResponse(['ok' => true, 'safety' => $safety, 'loading' => $load]);
        });
    }

    private function copy(Server $server, int $copy): Copy
    {
        $found = Copy::of($server)->find($copy);
        throw_unless($found && is_file($found->path()), new Refused('file_not_found', 404));

        return $found;
    }

    /** Puts a copy back on the server, beside what is there: under its own name, or with "back" added when that is taken. */
    public function restore(Request $request, Server $server, int $copy): JsonResponse
    {
        $this->may($request, $server, 'saves');

        return $this->alone($server, function () use ($server, $copy): JsonResponse {
            $found = $this->copy($server, $copy);
            $saves = $this->saves($server);
            $name = $found->save_name;
            for ($n = 1; $saves->find($name) !== null; $n++) {
                throw_if($n > 50, new Refused('exists', 409, ['name' => $name]));
                $name = mb_substr($found->save_name, 0, 90).'_back'.($n > 1 ? $n : '');
            }
            $this->api($server)->call('UploadSaveGame', ['SaveName' => $name, 'LoadSaveGame' => false, 'EnableAdvancedGameSettings' => false], 240, null, $found->path());
            $this->log($server, 'restore', ['name' => $name]);

            return new JsonResponse(['ok' => true, 'name' => $name]);
        });
    }

    public function copyDownload(Request $request, Server $server, int $copy): BinaryFileResponse
    {
        $this->may($request, $server, 'saves');
        $found = $this->copy($server, $copy);

        return response()->download($found->path(), "{$found->save_name}.sav", ['Content-Type' => 'application/octet-stream']);
    }

    public function copyRemove(Request $request, Server $server, int $copy): JsonResponse
    {
        $this->may($request, $server, 'saves');

        return $this->alone($server, function () use ($server, $copy): JsonResponse {
            $found = $this->copy($server, $copy);
            $this->log($server, 'copy_removed', ['name' => $found->save_name]);
            $found->remove();

            return new JsonResponse(['ok' => true]);
        });
    }
}
