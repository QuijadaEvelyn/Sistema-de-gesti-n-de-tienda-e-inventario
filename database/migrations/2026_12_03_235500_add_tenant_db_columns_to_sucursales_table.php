<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sucursales', function (Blueprint $table) {
            if (!Schema::hasColumn('sucursales', 'db_database')) {
                $table->string('db_database', 100)->nullable()->after('activa');
            }
            if (!Schema::hasColumn('sucursales', 'db_username')) {
                $table->string('db_username', 100)->nullable()->after('db_database');
            }
            if (!Schema::hasColumn('sucursales', 'db_password')) {
                $table->text('db_password')->nullable()->after('db_username');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sucursales', function (Blueprint $table) {
            $table->dropColumn(['db_database', 'db_username', 'db_password']);
        });
    }
};
