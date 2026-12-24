<?php

// For run.sh demo: the server of setup.php, running and untouched, so that the first set-up can be done by hand in the browser.
declare(strict_types=1);

use Pterodactyl\Facades\Daemon;
use Pterodactyl\Models\ServerVariable;

require __DIR__.'/setup.php';

$second->update(['server_id' => $server->id]);
ServerVariable::query()->updateOrCreate(['server_id' => $server->id, 'variable_id' => $egg->variables()->where('env_variable', 'RELIABLE_PORT')->value('id')], ['variable_value' => (string) (PORT + 1)]);
$files->createDirectory('FactoryGame', '/');
$files->createDirectory('Mods', '/FactoryGame');
$files->createDirectory('AreaActions', '/FactoryGame/Mods');
$files->putContent('/FactoryGame/Mods/AreaActions/AreaActions.uplugin', json_encode(['FriendlyName' => 'Area Actions', 'SemVersion' => '1.6.2']));
Daemon::server($server)->power('start');
$until(fn (): bool => $state() === 'running');
echo "It runs: /server/$server->uuidShort/satisfactorytools. Take it away with: bash tests/run.sh <panel> clean\n";
