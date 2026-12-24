<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;

/**
 * @property int $server_id
 * @property string $pin base64 SHA-256 of the public key of the certificate the person trusted
 * @property string|null $token
 * @property string|null $password the admin password, never sent to a browser
 */
final class Link extends Model
{
    protected $table = 'satfx_links';

    protected $guarded = [];

    protected $hidden = ['token', 'password'];

    protected function casts(): array
    {
        return ['token' => 'encrypted', 'password' => 'encrypted'];
    }

    public static function of(Server $server): ?self
    {
        $link = self::query()->where('server_id', $server->id)->first();
        // Another owner now: what the one before trusted and typed is not the next one's.
        if ($link !== null && (int) $link->getAttribute('owner_id') !== (int) $server->owner_id) {
            $link->delete();

            return null;
        }

        return $link;
    }
}
