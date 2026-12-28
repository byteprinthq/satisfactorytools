<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Support\Facades\File;
use Illuminate\Translation\FileLoader;
use Pterodactyl\Extensions\ExtensionProvider;
use Pterodactyl\Models\Server;
use Pterodactyl\Models\User;
use Pterodactyl\Services\Extensions\ExtensionSettingDefinition as Setting;
use Pterodactyl\Services\Extensions\ExtensionSettingsDefinition;

final class ToolsforSatisfactoryProvider extends ExtensionProvider
{
    public function boot(): void
    {
        Named::orStop($this->id(), $this->extensionPath());
        $this->loadExtensionTranslations();
        // The sentences for the activity log of the panel, which only reads its own files.
        $loader = $this->app->make('translator')->getLoader();
        if ($loader instanceof FileLoader) {
            $loader->addPath($this->extensionPath('resources', 'activity'));
        }
        $say = fn (string $key): string => (string) trans("ext-satisfactorytools::settings.$key");
        $this->registerPermissions($say('rights'), array_combine(
            $all = ['view', 'connect', 'saves', 'settings', 'console', 'restart'],
            array_map(fn (string $right): string => $say("right_$right"), $all),
        ));
        $this->registerSettings(new ExtensionSettingsDefinition($this->settings(), [
                Setting::make('eggs', 'eggs', [])->list(['max:191'], 100)->label($say('eggs'))->help($say('eggs_help')),
                Setting::make('copies', 'copies', 40, ['integer', 'between:1,200'])->field('number')->label($say('copies'))->help($say('copies_help')),
                Setting::make('copies_mb', 'copies_mb', 2000, ['integer', 'between:100,100000'])->field('number')->label($say('copies_mb'))->help($say('copies_mb_help')),
                Setting::make('days', 'days', 30, ['integer', 'between:1,365'])->field('number')->label($say('days'))->help($say('days_help')),
        ]));
        // Only for our own addresses: routes nobody asks for make every page of the panel slower.
        if (OwnRoutes::needed($this->id())) {
            $this->registerApiRoutes();
        }
        // The menu of every server asks this: it goes along with the panel's own answer.
        Along::with($this->id(), fn (User $user, Server $server): array => ['fits' => $user->can('ext.satisfactorytools.view', $server) && ControlController::fits($server)]);
        // The rows go with the server by themselves; the copies are files and are cleared here.
        // Gives nothing back: a false (no folder there) would stop every listener after this one, those of other extensions too.
        Server::deleted(static function (Server $server): void {
            rescue(static function () use ($server): void {
                File::deleteDirectory(Copy::folder($server->id));
            });
        });
        // Given to another person: the stored password goes at once (Link::of checks again, whichever way the owner changed).
        Server::updated(static function (Server $server): void {
            $server->wasChanged('owner_id') && rescue(static fn () => Link::query()->where('server_id', $server->id)->delete());
        });
    }
}
