<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Whose server it was: a password and safety copies are never handed to the next owner.
        foreach (['satfx_links', 'satfx_copies'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->unsignedInteger('owner_id')->nullable());
            DB::table($name)->update(['owner_id' => DB::raw("(select owner_id from servers where servers.id = $name.server_id)")]);
        }
        // When the game wrote the save a copy was made of, so that a deletion that goes on later does not fetch it again.
        Schema::table('satfx_copies', fn (Blueprint $table) => $table->string('save_at', 30)->nullable());
    }

    public function down(): void
    {
        Schema::table('satfx_copies', fn (Blueprint $table) => $table->dropColumn(['owner_id', 'save_at']));
        Schema::table('satfx_links', fn (Blueprint $table) => $table->dropColumn('owner_id'));
    }
};
