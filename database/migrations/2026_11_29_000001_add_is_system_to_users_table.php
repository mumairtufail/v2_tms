<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * users.is_system marks a company's system admin: an account created by the
 * super admin, which nobody else in the company can edit, deactivate or delete.
 *
 * Existing users are not flagged automatically, because nothing records who
 * created them. Use `php artisan users:system-admin {email}`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'is_system')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_system')->default(false)->after('is_super_admin');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'is_system')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('is_system');
            });
        }
    }
};
