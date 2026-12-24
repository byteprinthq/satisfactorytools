<?php

// A server and an egg of our own on the real panel and a real node, for panel.php and start.php. The server is fake.py, which only
// pretends to be the game. Whatever begins with satfx-, "Satisfactory test", its egg and its two ports are ours and go away at the end.
declare(strict_types=1);

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Pterodactyl\Contracts\Servers\CreatesServers;
use Pterodactyl\Contracts\Servers\DeletesServers;
use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\Allocation;
use Pterodactyl\Models\Egg;
use Pterodactyl\Models\EggVariable;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\Subuser;
use Pterodactyl\Models\User;

require '/app/vendor/autoload.php';
$app = require '/app/bootstrap/app.php';
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
$app->bind(Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, fn () => new class
{
    public function handle($request, $next)
    {
        return $next($request);
    }
});

const PORT = 59790;

$wrong = $asked = 0;
$is = function (string $what, mixed $want, mixed $got) use (&$wrong, &$asked): void {
    $asked++;
    if ($want !== $got) {
        $wrong++;
        echo "WRONG $what: wanted ", json_encode($want, JSON_UNESCAPED_UNICODE), ', got ', json_encode($got, JSON_UNESCAPED_UNICODE), "\n";
    }
};
$last = null;
$server = null;
$ask = function (?User $user, string $method, string $path, array $body = [], array $files = []) use ($app, $kernel, &$last, &$server): int {
    $app->forgetScopedInstances();
    $query = $method === 'GET' ? $body : [];
    $request = Request::create("/api/client/servers/$server->uuid/extensions/satisfactorytools$path", $method, $files === [] ? $query : $body, [], $files,
        ['HTTP_ACCEPT' => 'application/json', 'CONTENT_TYPE' => $files === [] ? 'application/json' : 'multipart/form-data'],
        $method === 'GET' || $files !== [] ? null : json_encode($body));
    $app->instance('request', $request);
    $app['auth']->forgetGuards();
    if ($user) {
        $app['auth']->guard('web')->setUser($user->fresh());
    }
    $last = $kernel->handle($request);
    if ($last->getStatusCode() >= 500) {
        echo "$method $path: ", substr((string) $last->getContent(), 0, 900), "\n";
    }

    return $last->getStatusCode();
};
$json = function (?string $key = null) use (&$last): mixed {
    return data_get(json_decode((string) $last->getContent(), true), $key);
};
$until = function (callable $good, int $seconds = 60): bool {
    for ($end = time() + $seconds; time() < $end; usleep(500_000)) {
        if ($good()) {
            return true;
        }
    }

    return false;
};

$clean = function (): void {
    foreach (Server::query()->where('name', 'Satisfactory test')->get() as $old) {
        app(DeletesServers::class)->withForce()->delete($old);
    }
    $egg = Egg::query()->where('name', 'Satisfactory test egg')->first();
    if ($egg !== null) {
        EggVariable::query()->where('egg_id', $egg->id)->delete();
        $egg->delete();
    }
    User::query()->where('username', 'like', 'satfx-%')->delete();
    Allocation::query()->where('ip_alias', 'satfx-test')->whereNull('server_id')->delete();
    // The tests run as root; the folder they leave must not stay theirs, or the web server cannot write into it.
    @rmdir(storage_path('app/satfx'));
};
if (($argv[1] ?? '') === 'clean') {
    $clean();
    exit("Cleaned.\n");
}
$clean();

$person = fn (string $name): User => User::query()->forceCreate(['uuid' => (string) Str::uuid(), 'username' => "satfx-$name", 'email' => "satfx-$name@example.test", 'name_first' => 'Test', 'name_last' => $name, 'password' => Str::random(60), 'language' => 'en', 'root_admin' => false]);
[$full, $viewer, $stranger, $boss] = [$person('full'), $person('viewer'), $person('stranger'), $person('owner')];

// The address of the test node. The panel then asks the node's own name, where run.sh has put the pretended API.
$node = Server::query()->firstOrFail()->node_id;
foreach ([PORT, PORT + 1] as $port) {
    Allocation::query()->forceCreate(['node_id' => $node, 'ip' => '127.0.0.1', 'ip_alias' => 'satfx-test', 'port' => $port]);
}
$egg = Egg::query()->where('name', 'Test game')->firstOrFail()->replicate();
$egg->forceFill(['uuid' => (string) Str::uuid(), 'name' => 'Satisfactory test egg', 'description' => 'A pretended server of the game.', 'startup' => 'python fake.py FactoryServer',
    'config_startup' => '{"done": "Server API listening"}', 'config_stop' => '^C', 'docker_images' => ['Test' => '~byteprint-satfx-test:1']])->save();
EggVariable::query()->forceCreate(['egg_id' => $egg->id, 'name' => 'Reliable port', 'description' => '', 'env_variable' => 'RELIABLE_PORT', 'default_value' => '8888', 'user_viewable' => true, 'user_editable' => false, 'rules' => 'required|integer']);
[$first, $second] = Allocation::query()->where('ip_alias', 'satfx-test')->orderBy('port')->get()->all();
$server = app(CreatesServers::class)->create(['name' => 'Satisfactory test', 'description' => '', 'owner_id' => $boss->id, 'egg_id' => $egg->id, 'image' => '~byteprint-satfx-test:1', 'startup' => $egg->startup,
    'environment' => ['RELIABLE_PORT' => '8888'], 'memory' => 512, 'swap' => 0, 'disk' => 2000, 'io' => 500, 'cpu' => 100, 'database_limit' => 0, 'allocation_limit' => 5, 'backup_limit' => 0,
    'allocation_id' => $first->id]);
$until(fn (): bool => $server->fresh()->status === null, 240);
$server = $server->fresh();

$files = Daemon::server($server)->files();
// A certificate as the game makes one: its own. The console line with its fingerprint is what fake.py prints.
$certificate = function () use ($files): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048]);
    $signed = openssl_csr_sign(openssl_csr_new(['commonName' => 'pretended'], $key), null, $key, 30);
    openssl_x509_export($signed, $cert);
    openssl_pkey_export($key, $private);
    $files->putContent('/cert.pem', $cert);
    $files->putContent('/key.pem', $private);
    $files->putContent('/print.txt', base64_encode(hash('sha256', openssl_pkey_get_details($key)['key'], true)));
};
$certificate();
$files->putContent('/fake.py', (string) file_get_contents(__DIR__.'/fake.py'));
// For run.sh, which starts the API beside the panel once the folder is ready.
file_put_contents('/tmp/satfx/uuid', $server->uuid);
$until(function (): bool {
    $line = @fsockopen('127.0.0.1', PORT, $code, $problem, 1);

    return $line !== false && fclose($line);
}, 300);
$state = fn (): string => (string) (json_decode((string) json_encode(Daemon::server($server)->details()), true)['state'] ?? '');
$power = function (string $signal, string $want) use (&$server, $state, $until): bool {
    Daemon::server($server)->power($signal);

    return $until(fn (): bool => $state() === $want, 180);
};
foreach ([[$full, ['control.console', 'control.start', 'control.stop', 'control.restart', 'file.read', 'file.read-content', ...array_map(fn ($r) => "ext.satisfactorytools.$r", ['view', 'connect', 'saves', 'settings', 'console', 'restart'])]], [$viewer, ['file.read', 'ext.satisfactorytools.view']]] as [$user, $rights]) {
    Subuser::query()->forceCreate(['user_id' => $user->id, 'server_id' => $server->id, 'permissions' => ['websocket.connect', ...$rights]]);
}
