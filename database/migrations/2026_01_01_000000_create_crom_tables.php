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
        Schema::create('crom_entries', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('collection');
            $table->string('site')->default('default');
            $table->ulid('origin_id')->nullable();
            $table->string('slug');
            $table->string('uri')->nullable();
            $table->string('status', 20)->default('draft');
            $table->dateTime('date')->nullable();
            $table->ulid('parent_id')->nullable();
            $table->integer('order')->nullable();
            $table->string('blueprint')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();

            $table->unique(['site', 'uri']);
            $table->index(['site', 'collection', 'slug']);
            $table->index(['collection', 'slug']);
            $table->index(['collection', 'status', 'date']);
            $table->index('parent_id');
            $table->index('origin_id');
        });

        Schema::create('crom_users', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('password');
            $table->boolean('super')->default(false);
            $table->json('data')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crom_users');
        Schema::dropIfExists('crom_entries');
    }
};
