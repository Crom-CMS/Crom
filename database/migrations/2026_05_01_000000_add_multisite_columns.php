<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Additive multi-site columns for installs that already ran the original schema.
 * Fresh installs get origin_id / (site, uri) from the create migration.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return config('crom.database.connection') ?: parent::getConnection();
    }

    public function up(): void
    {
        if (Schema::hasTable('crom_entries') && ! Schema::hasColumn('crom_entries', 'origin_id')) {
            Schema::table('crom_entries', function (Blueprint $table) {
                $table->ulid('origin_id')->nullable()->after('site');
                $table->index('origin_id');
            });
        }

        if (Schema::hasTable('crom_terms') && ! Schema::hasColumn('crom_terms', 'site')) {
            Schema::table('crom_terms', function (Blueprint $table) {
                $table->string('site')->default('default')->after('taxonomy');
                $table->ulid('origin_id')->nullable()->after('site');
            });
        }

        if (Schema::hasTable('crom_globals') && ! Schema::hasColumn('crom_globals', 'site')) {
            Schema::table('crom_globals', function (Blueprint $table) {
                $table->string('site')->default('default')->after('handle');
            });
        }

        if (Schema::hasTable('crom_menus') && ! Schema::hasColumn('crom_menus', 'site')) {
            Schema::table('crom_menus', function (Blueprint $table) {
                $table->string('site')->default('default')->after('handle');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('crom_entries') && Schema::hasColumn('crom_entries', 'origin_id')) {
            Schema::table('crom_entries', function (Blueprint $table) {
                $table->dropColumn('origin_id');
            });
        }
    }
};
