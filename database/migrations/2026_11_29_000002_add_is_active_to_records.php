<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Records are no longer deleted, only made inactive. These tables had no flag
 * for it. Everything that exists today stays active.
 */
return new class extends Migration
{
    private const TABLES = ['orders', 'manifests', 'equipment', 'customer_addresses', 'customer_commodities', 'customer_contacts'];

    public function up(): void
    {
        // Carriers had a nullable flag with no default, which would now read as inactive.
        DB::table('carriers')->whereNull('is_active')->update(['is_active' => true]);
        Schema::table('carriers', function (Blueprint $table) {
            $table->boolean('is_active')->default(true)->change();
        });

        foreach (self::TABLES as $name) {
            if (! Schema::hasColumn($name, 'is_active')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->boolean('is_active')->default(true)->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            if (Schema::hasColumn($name, 'is_active')) {
                Schema::table($name, function (Blueprint $table) {
                    $table->dropColumn('is_active');
                });
            }
        }
    }
};
