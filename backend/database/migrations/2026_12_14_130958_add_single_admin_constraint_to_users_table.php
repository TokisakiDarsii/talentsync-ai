<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedTinyInteger('admin_guard')
                ->nullable()
                ->storedAs("CASE WHEN role = 'admin' THEN 1 ELSE NULL END");

            $table->unique('admin_guard', 'users_single_admin_unique');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique('users_single_admin_unique');
            $table->dropColumn('admin_guard');
        });
    }
};