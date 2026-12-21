<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('mis_admin_id')->nullable()->unique()->after('id');
            $table->string('mis_role', 64)->nullable()->after('role');
            $table->string('phone', 32)->nullable()->after('email');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['mis_admin_id']);
            $table->dropColumn(['mis_admin_id', 'mis_role', 'phone']);
        });
    }
};
