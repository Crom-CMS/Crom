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
        Schema::create('crom_collections', function (Blueprint $table) {
            $table->string('handle')->primary();
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::create('crom_globals', function (Blueprint $table) {
            $table->string('handle');
            $table->string('site')->default('default');
            $table->string('title')->nullable();
            $table->string('blueprint')->nullable();
            $table->json('data')->nullable();
            $table->timestamps();

            $table->primary(['site', 'handle']);
        });

        Schema::create('crom_taxonomies', function (Blueprint $table) {
            $table->string('handle')->primary();
            $table->json('config')->nullable();
            $table->timestamps();
        });

        Schema::create('crom_menus', function (Blueprint $table) {
            $table->string('handle');
            $table->string('site')->default('default');
            $table->json('config')->nullable();
            $table->timestamps();

            $table->primary(['site', 'handle']);
        });

        Schema::create('crom_assets', function (Blueprint $table) {
            $table->string('path')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crom_assets');
        Schema::dropIfExists('crom_menus');
        Schema::dropIfExists('crom_taxonomies');
        Schema::dropIfExists('crom_globals');
        Schema::dropIfExists('crom_collections');
    }
};
