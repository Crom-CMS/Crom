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
        Schema::create('crom_terms', function (Blueprint $table) {
            $table->id();
            $table->string('taxonomy');
            $table->string('site')->default('default');
            $table->ulid('origin_id')->nullable();
            $table->string('slug');
            $table->json('data')->nullable();
            $table->timestamps();

            $table->unique(['taxonomy', 'site', 'slug']);
            $table->index('origin_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crom_terms');
    }
};
