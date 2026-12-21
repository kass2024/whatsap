<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->foreignId('agent_user_id')->nullable()->after('sender_type')->constrained('users')->nullOnDelete();
            $table->string('agent_name', 255)->nullable()->after('agent_user_id');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_user_id');
            $table->dropColumn('agent_name');
        });
    }
};
