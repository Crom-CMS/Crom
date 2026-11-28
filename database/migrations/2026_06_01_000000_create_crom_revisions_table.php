<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('crom.database.connection') ?: parent::getConnection();
    }

    public function up(): void
    {
        Schema::create('crom_revisions', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('entry_id');
            $table->string('collection');
            $table->string('site')->default('default');
            $table->ulid('user_id')->nullable();
            $table->string('action', 40)->default('save');
            $table->text('message')->nullable();
            $table->boolean('working')->default(false);
            $table->json('snapshot')->nullable();
            $table->timestamp('created_at');

            $table->index(['entry_id', 'working', 'created_at']);
            $table->index(['collection', 'site', 'entry_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crom_revisions');
    }
};
