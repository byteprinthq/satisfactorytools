<?php

declare(strict_types=1);

namespace ToolsforSatisfactory;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Pterodactyl\Models\Server;

/**
 * @property int $id
 * @property int $server_id
 * @property int|null $owner_id whose server it was
 * @property string|null $save_at when the game wrote the save
 * @property string $save_name
 * @property string $session
 * @property int $size
 * @property string $reason deleted or replaced
 * @property string $user_name
 * @property \Carbon\CarbonImmutable $created_at
 */
final class Copy extends Model
{
    protected $table = 'satfx_copies';

    protected $guarded = [];

    protected $casts = ['owner_id' => 'integer', 'size' => 'integer'];

    /**
     * The copies the owner of the server may see. Those of an owner before are kept from the next one and go when their days are over.
     *
     * @return Builder<Copy>
     */
    public static function of(Server $server): Builder
    {
        return self::query()->where('server_id', $server->id)->where('owner_id', $server->owner_id);
    }

    public static function folder(int $server): string
    {
        return storage_path("app/satfx/$server");
    }

    public function path(): string
    {
        return self::folder($this->server_id)."/{$this->id}.sav";
    }

    public function remove(): void
    {
        @unlink($this->path());
        $this->delete();
    }

    /** @return array<string, mixed> */
    public function shown(): array
    {
        return ['id' => $this->id, 'name' => $this->save_name, 'session' => $this->session, 'size' => $this->size, 'reason' => $this->reason, 'by' => $this->user_name, 'at' => $this->created_at->toAtomString()];
    }
}
