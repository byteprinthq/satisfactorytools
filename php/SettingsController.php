<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Pterodactyl\Models\Server;

final class SettingsController
{
    use Guards;

    public function show(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings');

        return new JsonResponse($this->read($this->api($server)));
    }

    /** @return array<string, mixed> */
    private function read(Api $api): array
    {
        $said = $api->call('GetServerOptions');
        $now = array_filter((array) Data::get($said, 'serverOptions', []), 'is_scalar');
        $pending = array_filter((array) Data::get($said, 'pendingServerOptions', []), 'is_scalar');
        $game = Data::get($api->call('QueryServerState'), 'serverGameState', []);
        $world = null;
        if (Data::get($game, 'isGameRunning', false)) {
            $rules = $api->call('GetAdvancedGameSettings');
            $values = array_filter((array) Data::get($rules, 'advancedGameSettings', Data::get($rules, 'appliedAdvancedGameSettings', [])), 'is_scalar');
            $world = ['creative' => (bool) Data::get($rules, 'creativeModeEnabled', false), 'values' => (object) ($values + Options::WORLD), 'reported' => array_keys($values)];
        }

        return ['server' => (object) $now, 'pending' => (object) $pending, 'kinds' => (object) array_intersect_key(Options::SERVER, $now + $pending), 'world' => $world];
    }

    public function update(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings');
        $sent = $request->validate(['values' => ['required', 'array', 'min:1', 'max:20']])['values'];

        return $this->alone($server, function () use ($server, $sent): JsonResponse {
            $api = $this->api($server);
            $known = $this->read($api);
            $values = [];
            foreach ($sent as $key => $value) {
                // Only what this server has, and only values of the right kind.
                $values[$key] = property_exists($known['kinds'], (string) $key) ? Options::server((string) $key, $value) : null;
                throw_if($values[$key] === null, new Refused('value', 422, ['name' => (string) $key]));
            }
            $api->call('ApplyServerOptions', ['UpdatedServerOptions' => $values]);
            $this->log($server, 'options', ['name' => implode(', ', array_keys($values))]);
            $after = $this->read($api);
            $lost = array_values(array_filter(array_keys($values), fn (string $key): bool => ! Options::same(((array) $after['pending'])[$key] ?? ((array) $after['server'])[$key] ?? '', $values[$key])));

            return new JsonResponse($after + ['lost' => $lost]);
        });
    }

    /** Advanced game settings. The first one switches the world to creative mode for good: no achievements any more. */
    public function world(Request $request, Server $server): JsonResponse
    {
        $this->may($request, $server, 'settings');
        $sent = $request->validate(['values' => ['required', 'array', 'min:1', 'max:30'], 'forGood' => ['boolean']]);

        return $this->alone($server, function () use ($request, $server, $sent): JsonResponse {
            $api = $this->api($server);
            $known = $this->read($api);
            $world = $known['world'] ?? throw new Refused('no_game');
            $values = [];
            foreach ($sent['values'] as $key => $value) {
                $values[$key] = property_exists($world['values'], (string) $key) ? Options::world((string) $key, $value) : null;
                throw_if($values[$key] === null, new Refused('value', 422, ['name' => (string) $key]));
            }
            $safety = null;
            if (! $world['creative']) {
                throw_unless($request->boolean('forGood'), new Refused('for_good', 422));
                // The way back: the world as it was before creative mode.
                $safety = (new Saves($server, $api))->safety('before-creative');
            }
            $api->call('ApplyAdvancedGameSettings', ['AppliedAdvancedGameSettings' => $values]);
            $this->log($server, 'world', ['name' => implode(', ', array_keys($values))]);
            $after = $this->read($api);
            $now = (array) ($after['world']['values'] ?? []);
            $lost = array_values(array_filter(array_keys($values), fn (string $key): bool => ! Options::same($now[$key] ?? '', $values[$key])));

            return new JsonResponse($after + ['lost' => $lost, 'safety' => $safety]);
        });
    }
}
