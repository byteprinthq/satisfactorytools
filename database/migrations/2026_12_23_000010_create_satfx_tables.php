<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // How the panel knows one server: the key of its certificate, and what it may say to it (encrypted).
        Schema::create('satfx_links', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->unique();
            $table->string('pin', 64);
            $table->text('token')->nullable();
            $table->text('password')->nullable();
            $table->string('trusted_by');
            $table->timestamps();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
        // Saves the panel kept before something deleted or replaced them.
        Schema::create('satfx_copies', function (Blueprint $table): void {
            $table->id();
            $table->unsignedInteger('server_id')->index();
            $table->string('save_name');
            $table->string('session');
            $table->unsignedBigInteger('size');
            $table->string('reason', 10);
            $table->string('user_name');
            $table->timestamps();
            $table->foreign('server_id')->references('id')->on('servers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('satfx_copies');
        Schema::dropIfExists('satfx_links');
    }
};
