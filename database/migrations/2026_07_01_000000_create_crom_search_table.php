<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('crom.database.connection') ?: parent::getConnection();
    }

    public function up(): void
    {
        Schema::create('crom_search', function (Blueprint $table) {
            $table->string('id');
            $table->string('index_name');
            $table->string('site')->default('default');
            $table->string('result_type', 40)->default('entry');
            $table->string('reference');
            $table->string('title');
            $table->string('url')->nullable();
            $table->text('body')->nullable();
            $table->json('fields')->nullable();
            $table->timestamps();

            $table->primary(['index_name', 'site', 'id']);
            $table->index(['index_name', 'site']);
        });

        $connection = $this->getConnection() ?: config('database.default');
        $driver = DB::connection($connection)->getDriverName();

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::connection($connection)->statement(
                'alter table crom_search add fulltext crom_search_fulltext (title, body)'
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crom_search');
    }
};
