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
        Schema::create('crom_settings', function (Blueprint $table) {
            $table->string('handle')->primary();
            $table->json('data')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('crom_settings');
    }
};
