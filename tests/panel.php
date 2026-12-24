<?php

// Every route through the real panel, a real node and the pretended server.
// docker cp . <panel>:/tmp/satfx && docker exec <panel> php /tmp/satfx/tests/panel.php [keep]
declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Facades\Extensions;
use Pterodactyl\Models\ActivityLog;
use Pterodactyl\Models\Server;
use ToolsforSatisfactory\Copy;
use ToolsforSatisfactory\Deadline;
use ToolsforSatisfactory\Space;
use ToolsforSatisfactory\Link;

require __DIR__.'/setup.php';

// The panel writes "Failed to load" for any exception it was not told is only a refusal.
// Line by line: the panel's logs can be larger than the memory of this script.
$failures = function (): int {
    $n = 0;
    foreach (glob(storage_path('logs/*.log')) ?: [] as $file) {
        foreach (new SplFileObject($file) as $line) {
            $n += substr_count((string) $line, 'Failed to load "satisfactorytools"');
        }
    }

    return $n;
};
$failedBefore = $failures();
DB::table('extensions')->where('identifier', 'satisfactorytools')->update(['error' => null]);

try {
    $routes = [
        ['GET', '/', 200], ['POST', '/trust', 403], ['POST', '/claim', 403], ['POST', '/signin', 403], ['DELETE', '/link', 403], ['POST', '/name', 403], ['POST', '/player-password', 403],
        ['GET', '/saves', 403], ['POST', '/saves', 403], ['POST', '/saves/load', 403], ['POST', '/saves/new', 403], ['POST', '/saves/delete', 403], ['POST', '/saves/delete-session', 403],
        ['POST', '/saves/autoload', 403], ['GET', '/saves/download', 403], ['POST', '/saves/upload', 403], ['POST', '/copies/1/restore', 403], ['GET', '/copies/1', 403], ['DELETE', '/copies/1', 403],
        ['GET', '/settings', 403], ['PUT', '/settings', 403], ['PUT', '/settings/world', 403], ['POST', '/restart', 403], ['POST', '/command', 403], ['GET', '/mods', 403], ['GET', '/here', 200],
    ];
    foreach ($routes as [$method, $path, $want]) {
        $is("viewer $method $path", $want, $ask($viewer, $method, $path));
        $is("stranger $method $path", 404, $ask($stranger, $method, $path));
        $is("guest $method $path", 401, $ask(null, $method, $path));
    }
    $ask($full, 'GET', '/here');
    $is('fits', true, $json('fits'));

    // Off
    $is('off', 200, $ask($full, 'GET', '/'));
    $is('off state', ['off', 'reliable_port'], [$json('state'), $json('warnings.0.word')]);
    $server->variables()->where('env_variable', 'RELIABLE_PORT')->first();
    Pterodactyl\Models\ServerVariable::query()->updateOrCreate(['server_id' => $server->id, 'variable_id' => $egg->variables()->where('env_variable', 'RELIABLE_PORT')->value('id')], ['variable_value' => (string) (PORT + 1)]);
    $second->update(['server_id' => $server->id]);
    $server = $server->fresh();
    $ask($full, 'GET', '/');
    $is('port there', [], $json('warnings'));

    // Trust
    // Somebody writes a fingerprint into the chat: only the game's own line counts.
    $files->putContent('/chat.txt', 'LogNet: Display: Chat: someone: LogServer: Warning: SHA256:'.base64_encode(random_bytes(32)));
    $is('starts', true, $power('start', 'running'));
    $is('untrusted', 200, $ask($full, 'GET', '/'));
    $is('untrusted state, chat does not count', ['untrusted', 'same'], [$json('state'), $json('cert.said')]);
    $files->deleteFiles('/', ['chat.txt']);
    $pin = $json('cert.pin');
    $is('saves before trust', 409, $ask($full, 'GET', '/saves'));
    $is('wrong pin', 409, $ask($full, 'POST', '/trust', ['pin' => base64_encode(random_bytes(32))]));
    $is('nothing stored', 0, Link::query()->count());
    $is('trust', 200, $ask($full, 'POST', '/trust', ['pin' => $pin]));

    // Claim
    $ask($full, 'GET', '/');
    $is('unclaimed', 'unclaimed', $json('state'));
    foreach ([['name' => '', 'password' => 'secret-pass'], ['name' => 'x', 'password' => 'short'], ['name' => "a\nb", 'password' => 'secret-pass'], ['name' => 'x', 'password' => 'secret-pass', 'player' => 'secret-pass']] as $bad) {
        $is('bad claim '.json_encode($bad), 422, $ask($full, 'POST', '/claim', $bad));
    }
    $is('claim', 200, $ask($full, 'POST', '/claim', ['name' => 'Factory مصنع', 'password' => 'secret-pass-1', 'player' => 'friends-only']));
    $is('player set', true, $json('player'));
    $link = Link::of($server);
    $is('password stored', 'secret-pass-1', $link->password);
    $is('not readable in the database', false, str_contains((string) $link->getRawOriginal('password'), 'secret'));
    $is('never shown', false, str_contains(json_encode($link), 'secret'));
    $ask($full, 'GET', '/');
    $is('ready', ['ready', false, 'no', 'no_session'], [$json('state'), $json('game.running'), $json('open'), $json('warnings.0.word')]);
    $is('no secret in answer', false, str_contains((string) $last->getContent(), 'secret'));

    // Sign in again, wrong password, reset server
    $is('forget', 200, $ask($full, 'DELETE', '/link'));
    $ask($full, 'POST', '/trust', ['pin' => $pin]);
    $ask($full, 'GET', '/');
    $is('signin state', 'signin', $json('state'));
    $is('wrong password', 409, $ask($full, 'POST', '/signin', ['password' => 'nope-nope']));
    $is('word', 'wrong_password', $json('stop'));
    $is('signin', 200, $ask($full, 'POST', '/signin', ['password' => 'secret-pass-1']));
    Link::of($server)->update(['token' => 'stale.token']);
    $ask($full, 'GET', '/');
    $is('signs in again by itself', 'ready', $json('state'));

    // Saves
    $is('save without game', 409, $ask($full, 'POST', '/saves', ['name' => 'one']));
    $is('new game', 200, $ask($full, 'POST', '/saves/new', ['session' => 'Alpha', 'start' => 'Rocky Desert', 'skip' => true]));
    $is('no safety without game', null, $json('safety'));
    $is('bad start', 422, $ask($full, 'POST', '/saves/new', ['session' => 'B', 'start' => 'Moon', 'skip' => true]));
    $is('same session', 409, $ask($full, 'POST', '/saves/new', ['session' => 'alpha', 'start' => '', 'skip' => true]));
    foreach (['../x', 'a/b', "a\nb", '', '.hidden', str_repeat('a', 101)] as $bad) {
        $is('bad name '.json_encode($bad), 422, $ask($full, 'POST', '/saves', ['name' => $bad]));
    }
    $is('save', 200, $ask($full, 'POST', '/saves', ['name' => 'first base']));
    $is('exists', 409, $ask($full, 'POST', '/saves', ['name' => 'first base']));
    $is('replace', 200, $ask($full, 'POST', '/saves', ['name' => 'first base', 'replace' => true]));
    $is('copy of replaced', 'replaced', Copy::query()->where('server_id', $server->id)->value('reason'));
    $is('list', 200, $ask($full, 'GET', '/saves'));
    $is('listed', ['Alpha', 2], [$json('sessions.0.name'), count($json('sessions.0.saves'))]);
    $is('autoload', 200, $ask($full, 'POST', '/saves/autoload', ['session' => 'Alpha']));
    $is('load', 200, $ask($full, 'POST', '/saves/load', ['name' => 'first base']));
    $safety = $json('safety');
    $is('safety save made', true, is_string($safety) && str_starts_with($safety, 'Alpha_before-load_'));
    $is('load missing', 404, $ask($full, 'POST', '/saves/load', ['name' => 'nothing']));
    $files->putContent('/nosave', '1');
    $is('no safety no load', 409, $ask($full, 'POST', '/saves/load', ['name' => 'first base']));
    $is('its word', 'no_safety', $json('stop'));
    $is('restart refused without save', 409, $ask($full, 'POST', '/restart'));
    $is('its word 2', 'no_save', $json('stop'));
    $files->deleteFiles('/', ['nosave']);

    $is('download', 200, $ask($full, 'GET', '/saves/download', ['name' => 'first base']));
    $bytes = file_get_contents($last->getFile()->getPathname());
    $is('download bytes', $files->getContent('/saves/first base.sav'), $bytes);
    $is('download missing', 409, $ask($full, 'GET', '/saves/download', ['name' => 'nothing']));

    $temp = tempnam('/tmp', 'up');
    file_put_contents($temp, $bytes);
    $upload = fn (string $name = 'first base.sav') => ['file' => new UploadedFile($temp, $name, 'application/octet-stream', null, true)];
    $is('upload', 200, $ask($full, 'POST', '/saves/upload', ['name' => 'from home', 'load' => '0', 'replace' => '0'], $upload()));
    $is('upload arrived whole', $bytes, $files->getContent('/saves/from home.sav'));
    $is('upload over', 409, $ask($full, 'POST', '/saves/upload', ['name' => 'from home', 'load' => '0', 'replace' => '0'], $upload()));
    file_put_contents($temp, 'this is not a save at all');
    $is('not a save', 422, $ask($full, 'POST', '/saves/upload', ['name' => 'junk', 'load' => '0', 'replace' => '0'], $upload()));

    $is('delete', 200, $ask($full, 'POST', '/saves/delete', ['name' => 'from home']));
    $copy = Copy::query()->find($json('copy'));
    $is('copy holds the bytes', $bytes, file_get_contents($copy->path()));
    $is('gone', false, str_contains(json_encode($files->getDirectory('/saves')), 'from home'));
    $is('restore', 200, $ask($full, 'POST', "/copies/$copy->id/restore"));
    $is('back byte for byte', $bytes, $files->getContent('/saves/from home.sav'));
    $is('restore beside', 200, $ask($full, 'POST', "/copies/$copy->id/restore"));
    $is('name beside', 'from home_back', $json('name'));
    $is('copy download', 200, $ask($full, 'GET', "/copies/$copy->id"));
    $is('other copy', 404, $ask($full, 'GET', '/copies/999999'));
    $is('copy remove', 200, $ask($full, 'DELETE', "/copies/$copy->id"));
    $is('file gone', false, is_file($copy->path()));

    $is('delete running session', 409, $ask($full, 'POST', '/saves/delete-session', ['session' => 'Alpha']));
    $ask($full, 'POST', '/saves/new', ['session' => 'Beta', 'start' => '', 'skip' => false]);
    $is('safety before new game', true, str_starts_with((string) $json('safety'), 'Alpha_before-new-game_'));
    $ask($full, 'GET', '/saves');
    $alpha = count(collect($json('sessions'))->firstWhere('name', 'Alpha')['saves']);
    $is('delete session', 200, $ask($full, 'POST', '/saves/delete-session', ['session' => 'Alpha']));
    $is('all copied', $alpha, $json('copies'));
    $ask($full, 'GET', '/saves');
    $is('one left', ['Beta'], array_column($json('sessions'), 'name'));

    // Settings
    $is('settings', 200, $ask($full, 'GET', '/settings'));
    $is('kinds', 'seconds', $json('kinds')['FG.AutosaveInterval'] ?? null);
    $is('change', 200, $ask($full, 'PUT', '/settings', ['values' => ['FG.AutosaveInterval' => 600, 'FG.DSAutoPause' => false, 'FG.NetworkQuality' => 3]]));
    $is('taken', [[], '600', 'False', '3'], [$json('lost'), $json('server')['FG.AutosaveInterval'], $json('server')['FG.DSAutoPause'], $json('pending')['FG.NetworkQuality']]);
    foreach ([['FG.AutosaveInterval' => 1], ['FG.AutosaveInterval' => '600'], ['FG.NetworkQuality' => 9], ['FG.Unknown' => true], ['FG.DSAutoPause' => 'yes']] as $bad) {
        $is('bad value '.json_encode($bad), 422, $ask($full, 'PUT', '/settings', ['values' => $bad]));
    }
    $is('world needs yes', 422, $ask($full, 'PUT', '/settings/world', ['values' => ['FG.GameRules.NoPower' => true]]));
    $is('its word 3', 'for_good', $json('stop'));
    $is('world', 200, $ask($full, 'PUT', '/settings/world', ['values' => ['FG.GameRules.NoPower' => true], 'forGood' => true]));
    $is('creative', [true, 'True', []], [$json('world.creative'), $json('world.values')['FG.GameRules.NoPower'], $json('lost')]);
    $is('saved before creative', true, str_starts_with((string) $json('safety'), 'Beta_before-creative_'));
    $is('world bad key', 422, $ask($full, 'PUT', '/settings/world', ['values' => ['FG.GameRules.Nope' => true]]));

    // Connection
    $is('rename', 200, $ask($full, 'POST', '/name', ['name' => 'New name']));
    $is('player password off', 200, $ask($full, 'POST', '/player-password', ['password' => '']));
    $ask($full, 'GET', '/');
    $is('open warns', true, in_array('open', array_column($json('warnings'), 'word'), true));
    $is('same as admin', 409, $ask($full, 'POST', '/player-password', ['password' => 'secret-pass-1']));
    $files->putContent('/slow', '1');
    $ask($full, 'GET', '/');
    $is('slow warns', true, in_array('slow', array_column($json('warnings'), 'word'), true));
    $files->deleteFiles('/', ['slow']);

    // Console
    $is('command', 200, $ask($full, 'POST', '/command', ['command' => 'server.SaveGame x']));
    $is('answer', 'You said: server.SaveGame x', $json('result'));
    foreach (['server.GenerateAPIToken', 'SERVER.invalidateapitokens', 'FG.DedicatedServer.AllowInsecureLocalAccess 1', "a\nquit"] as $bad) {
        $is('closed command '.json_encode($bad), 422, $ask($full, 'POST', '/command', ['command' => $bad]));
    }

    // Mods
    $is('no mods', 200, $ask($full, 'GET', '/mods'));
    $is('none', [], $json('mods'));
    $files->createDirectory('FactoryGame', '/');
    $files->createDirectory('Mods', '/FactoryGame');
    $files->createDirectory('AreaActions', '/FactoryGame/Mods');
    $files->putContent('/FactoryGame/Mods/AreaActions/AreaActions.uplugin', json_encode(['FriendlyName' => 'Area Actions', 'SemVersion' => '1.2.3']));
    $ask($full, 'GET', '/mods');
    $is('mod', [['ref' => 'AreaActions', 'name' => 'Area Actions', 'version' => '1.2.3']], $json('mods'));

    // Repairs of the audit. Each of these was wrong before.
    $set = fn (array $values) => Extensions::settings('satisfactorytools')->setMany($values);
    $copies = fn (): int => Copy::query()->where('server_id', $server->id)->count();
    $names = function () use ($ask, $json, $full): array {
        $ask($full, 'GET', '/saves');

        return collect($json('sessions'))->flatMap(fn (array $one): array => array_column($one['saves'], 'name'))->all();
    };
    DB::table('extensions')->where('identifier', 'satisfactorytools')->update(['error' => null]);

    // 6. A second command behind "|"
    foreach (['help | quit', 'server.SaveGame x|help'] as $bad) {
        $is('closed command '.$bad, 422, $ask($full, 'POST', '/command', ['command' => $bad]));
    }

    // 4. Words that are no words, from a mod's file and from the game
    $files->createDirectory('Odd', '/FactoryGame/Mods');
    $files->putContent('/FactoryGame/Mods/Odd/Odd.uplugin', '{"FriendlyName":["x"],"SemVersion":{"a":1},"VersionName":["y"]}');
    $is('odd mod', 200, $ask($full, 'GET', '/mods'));
    $is('odd mod keeps its folder name', ['ref' => 'Odd', 'name' => 'Odd', 'version' => ''], collect($json('mods'))->firstWhere('ref', 'Odd'));
    $files->putContent('/odd', '1');
    $is('odd overview', 200, $ask($full, 'GET', '/'));
    $is('odd words left out', ['', ''], [$json('game.session'), $json('game.autoload')]);
    $is('odd saves', 200, $ask($full, 'GET', '/saves'));
    $is('odd command', 200, $ask($full, 'POST', '/command', ['command' => 'help']));
    $is('odd result left out', '', $json('result'));
    $files->deleteFiles('/', ['odd']);
    $is('not marked as broken', null, DB::table('extensions')->where('identifier', 'satisfactorytools')->value('error'));

    // 1. Safety copies keep their number and size at once, not after ten minutes
    $set(['copies' => 3, 'copies_mb' => 2000]);
    $ask($full, 'POST', '/saves', ['name' => 'busy']);
    for ($i = 0; $i < 8; $i++) {
        $ask($full, 'POST', '/saves', ['name' => 'busy', 'replace' => true]);
    }
    $is('number kept', true, $copies() <= 3);
    $is('files too', true, count(glob(Copy::folder($server->id).'/*.sav') ?: []) <= 3);
    $set(['copies' => 1]);
    $is('one place, replace', 200, $ask($full, 'POST', '/saves', ['name' => 'busy', 'replace' => true]));
    $is('the newest stays', 1, $copies());
    $set(['copies' => 40, 'copies_mb' => 0]);
    $before = [$copies(), $files->getContent('/saves/busy.sav')];
    $is('no room in the quota', 409, $ask($full, 'POST', '/saves', ['name' => 'busy', 'replace' => true]));
    $is('its word', 'copies_full', $json('stop'));
    $is('nothing replaced', $before, [$copies(), $files->getContent('/saves/busy.sav')]);
    $set(['copies_mb' => 2000]);
    class_exists(Space::class) && Space::$free = fn (): int => 300 * 1024 * 1024;
    $is('disk nearly full', 409, $ask($full, 'POST', '/saves', ['name' => 'busy', 'replace' => true]));
    $is('its word disk', 'panel_full', $json('stop'));
    // 5. The same for a download
    $is('download with the disk nearly full', 409, $ask($full, 'GET', '/saves/download', ['name' => 'busy']));
    class_exists(Space::class) && Space::$free = null;
    $is('download works', 200, $ask($full, 'GET', '/saves/download', ['name' => 'busy']));
    if ($last->getStatusCode() === 200) {
        $is('not in /tmp', true, str_starts_with($last->getFile()->getPathname(), storage_path('app/satfx')));
        @unlink($last->getFile()->getPathname());
    }

    // 5 and 7. While a change runs, nothing else changes, and nothing big is fetched
    $first = Copy::query()->where('server_id', $server->id)->orderByDesc('id')->value('id');
    $held = Cache::lock('satfx:'.$server->id, 60);
    $held->get();
    foreach ([['GET', '/saves/download', ['name' => 'busy']], ['DELETE', "/copies/$first", []], ['POST', '/saves/autoload', ['session' => 'Beta']], ['POST', '/name', ['name' => 'Other']],
        ['POST', '/player-password', ['password' => '']], ['POST', '/signin', ['password' => 'secret-pass-1']], ['DELETE', '/link', []]] as [$method, $path, $body]) {
        $is("busy: $method $path", 423, $ask($full, $method, $path, $body));
    }
    $held->release();
    $is('copy still there', true, Copy::query()->whereKey($first)->exists());
    $is('link still there', true, Link::of($server) !== null);

    // 2. A long deletion stops in time, frees the lock and goes on where it stopped
    $ask($full, 'POST', '/saves/new', ['session' => 'Long', 'start' => '', 'skip' => true]);
    foreach (['l1', 'l2', 'l3'] as $name) {
        $ask($full, 'POST', '/saves', ['name' => $name]);
    }
    $ask($full, 'POST', '/saves/new', ['session' => 'Gamma', 'start' => '', 'skip' => true]);
    $ask($full, 'GET', '/saves');
    $long = count(collect($json('sessions'))->firstWhere('name', 'Long')['saves'] ?? []);
    $kept = $copies();
    $files->putContent('/lag', '3');
    class_exists(Deadline::class) && Deadline::$budget = 9;
    $started = time();
    $is('too long for one go', 409, $ask($full, 'POST', '/saves/delete-session', ['session' => 'Long']));
    $is('its word long', 'unfinished', $json('stop'));
    $is('came back in time', true, time() - $started <= 12);
    $done = $copies() - $kept;
    $is('some copied', true, $done > 0 && $done < $long);
    $is('nothing deleted yet', true, in_array('l1', $names(), true));
    $free = Cache::lock('satfx:'.$server->id, 5);
    $is('lock is free', true, $free->get());
    $free->release();
    $files->deleteFiles('/', ['lag']);
    class_exists(Deadline::class) && Deadline::$budget = Deadline::BUDGET;
    $is('again', 200, $ask($full, 'POST', '/saves/delete-session', ['session' => 'Long']));
    $is('each copied once', $long, $copies() - $kept);
    $is('gone now', false, in_array('l1', $names(), true));

    // 7. The safety saves on the game server do not pile up
    $ask($full, 'POST', '/saves', ['name' => 'mine']);
    for ($i = 0; $i < 7; $i++) {
        sleep(1);
        $ask($full, 'POST', '/saves/load', ['name' => 'mine']);
    }
    $mine = $names();
    $safe = array_filter($mine, fn (string $name): bool => preg_match('/^Gamma_before-(load|new-game|upload|creative)_\d{8}-\d{6}$/', $name) === 1);
    $is('old safety saves tidied', true, count($safe) > 0 && count($safe) <= 5);
    $is('own saves stay', true, in_array('mine', $mine, true));

    // Zrzur: the owner hears what somebody else did to the games. Without Zrzur Bot on the panel this part is skipped, and said so.
    if (class_exists(\ZrzurBot\Hand::class) && app(\Pterodactyl\Services\Extensions\ExtensionRepository::class)->enabled()->has('zrzurbot')) {
        $bot = \ZrzurBot\Bot::settings();
        $made = [];
        // Where the bot has no token of its own, a pretended one that leads nowhere; taken away again below.
        if (! \ZrzurBot\Bot::ready()) {
            $bot->setSecret('token', 'pretended_'.bin2hex(random_bytes(24)));
            $made = ['token' => true, 'bot_id' => '01ZB0T000000000000000000AA', 'server_id' => '01SERVER0000000000000000AA', 'api' => 'http://127.0.0.1:9', 'private_network' => true];
            foreach (array_diff_key($made, ['token' => true]) as $key => $value) {
                $bot->set($key, $value);
            }
        }
        $queue = config('queue.default');
        config(['queue.default' => 'null']);
        \ZrzurBot\Link::query()->create(['user_id' => $boss->id, 'zrzur_id' => '01ZB0T00000000000000SATFX1', 'name' => 'satfx']);
        \ZrzurBot\Prefs::query()->updateOrCreate(['user_id' => $boss->id], ['chosen_at' => now(), 'choices' => []]);
        $told = fn (): array => \ZrzurBot\Entry::query()->where(['kind' => 'person', 'user_id' => $boss->id])->orderBy('id')->pluck('event')->all();
        try {
            $ask($full, 'POST', '/saves/new', ['session' => 'Passing', 'start' => '', 'skip' => true]);
            $ask($full, 'POST', '/saves/load', ['name' => 'mine']);
            $ask($full, 'POST', '/saves/delete-session', ['session' => 'Passing']);
            $is('owner is told', ['satisfactorytools.game_replaced', 'satisfactorytools.game_replaced', 'satisfactorytools.session_deleted'], $told());
            \ZrzurBot\Entry::query()->where(['kind' => 'person', 'user_id' => $boss->id])->delete();
            $ask($boss, 'POST', '/saves/load', ['name' => 'mine']);
            $is('own deeds are not told', [], $told());
        } finally {
            \ZrzurBot\Entry::query()->where(['kind' => 'person', 'user_id' => $boss->id])->delete();
            \ZrzurBot\Link::query()->where('user_id', $boss->id)->delete();
            \ZrzurBot\Prefs::query()->whereKey($boss->id)->delete();
            foreach (array_keys($made) as $key) {
                $bot->forget($key);
            }
            config(['queue.default' => $queue]);
        }
    } else {
        echo "zrzur: skipped, this panel has no Zrzur Bot\n";
    }

    // 3. Another owner: neither the password nor the old owner's copies
    $owner = $server->owner_id;
    $old = Copy::query()->where('server_id', $server->id)->orderByDesc('id')->value('id');
    Server::query()->whereKey($server->id)->update(['owner_id' => $stranger->id]);
    $ask($stranger, 'GET', '/');
    $is('new owner is not signed in', 'untrusted', $json('state'));
    $is('password gone', 0, Link::query()->where('server_id', $server->id)->whereNotNull('password')->count());
    $is('old copy closed to the new owner', 404, $ask($stranger, 'GET', "/copies/$old"));
    $ask($stranger, 'GET', '/');
    $ask($stranger, 'POST', '/trust', ['pin' => $json('cert.pin')]);
    $ask($stranger, 'POST', '/signin', ['password' => 'secret-pass-1']);
    $is('not restored either', 404, $ask($stranger, 'POST', "/copies/$old/restore"));
    $ask($stranger, 'GET', '/saves');
    $is('no old copy listed', [], $json('copies'));
    Server::query()->whereKey($server->id)->update(['owner_id' => $owner]);
    $ask($full, 'GET', '/');
    $ask($full, 'POST', '/trust', ['pin' => $json('cert.pin')]);
    $is('signed in again', 200, $ask($full, 'POST', '/signin', ['password' => 'secret-pass-1']));
    $is('the owner again sees the old copies', 200, $ask($full, 'GET', "/copies/$old"));
    $set(['copies' => 40]);

    // Folders a person has filled: read without the panel's own checked list, inside the memory a request has.
    $zip = tempnam('/tmp', 'big');
    $archive = new ZipArchive();
    $archive->open($zip, ZipArchive::OVERWRITE);
    for ($n = 0; $n < 20_000; $n++) {
        $archive->addFromString(sprintf('FactoryGame/Mods/player-%05d.dat', $n), '');
        $archive->addFromString(sprintf('FactoryGame/Saved/Logs/old-%05d.log', $n), '');
    }
    $archive->close();
    $files->putContent('/big.zip', (string) file_get_contents($zip));
    $files->decompressFile('/', 'big.zip');
    $files->deleteFiles('/', ['big.zip']);
    unlink($zip);
    $limit = ini_get('memory_limit');
    gc_collect_cycles();
    ini_set('memory_limit', (string) (memory_get_usage(true) + 80 * 1024 * 1024));
    $is('20,000 files among the mods', 200, $ask($full, 'GET', '/mods'));
    $is('the mod is still found', 'Area Actions', collect($json('mods'))->firstWhere('ref', 'AreaActions')['name'] ?? null);
    // A print that no line holds: whatever the console still has, the answer comes and is not "same".
    $is('20,000 files among the logs', true, in_array(\ToolsforSatisfactory\Cert::said($server, str_repeat('a', 43).'='), ['other', 'unsaid'], true));
    ini_set('memory_limit', $limit);

    // Restart
    $is('restart', 200, $ask($full, 'POST', '/restart'));
    $is('saved first', 'Gamma_before-restart', $json('saved'));
    sleep(3);
    $is('back up', true, $until(fn (): bool => $state() === 'running'));

    // A new certificate: nothing is sent to it.
    $certificate();
    $power('restart', 'running');
    sleep(3);
    $ask($full, 'GET', '/');
    $is('changed', 'changed', $json('state'));
    $is('saves closed', 409, $ask($full, 'GET', '/saves'));
    $is('cert word', 'cert_changed', $json('stop'));
    $ask($full, 'GET', '/');
    $new = $json('cert.pin');
    $is('new pin', true, is_string($new) && $new !== $pin);
    $is('trust new', 200, $ask($full, 'POST', '/trust', ['pin' => $new]));
    $is('secrets forgotten', [null, null], [Link::of($server)->token, Link::of($server)->password]);
    $ask($full, 'GET', '/');
    $is('sign in again', 'signin', $json('state'));

    $is('activity logged', true, ActivityLog::query()->where('event', 'like', 'server:satisfactorytools.%')->count() > 15);
    $is('nothing secret logged', 0, ActivityLog::query()->where('properties', 'like', '%secret-pass%')->count());
    $is('stops', true, $power('stop', 'offline'));
} finally {
    $id = $server->id;
    if (($argv[1] ?? '') !== 'keep') {
        // Deleting a server that has no folder of ours must not silence whoever listens after us.
        $heard = false;
        Server::deleted(static function (Server $one) use (&$heard): void {
            $heard = true;
        });
        app('events')->dispatch('eloquent.deleted: '.Server::class, (new Server())->forceFill(['id' => 987_654_321]));
        $is('a listener after ours still runs', true, $heard);
        $second->update(['server_id' => null]);
        $clean();
        $is('copies gone with the server', false, is_dir(Copy::folder($id)));
    }
    $is('never marked as failed', [null, $failedBefore], [DB::table('extensions')->where('identifier', 'satisfactorytools')->value('error'), $failures()]);
    echo "$asked checks, $wrong wrong\n";
}
exit($wrong === 0 ? 0 : 1);
