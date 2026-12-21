<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (! Schema::hasColumn('conversations', 'transfer_reason')) {
                $table->string('transfer_reason', 500)->nullable()->after('assigned_to');
            }
            if (! Schema::hasColumn('conversations', 'transferred_by')) {
                $table->foreignId('transferred_by')->nullable()->after('transfer_reason')->constrained('users')->nullOnDelete();
            }
            if (! Schema::hasColumn('conversations', 'transferred_at')) {
                $table->timestamp('transferred_at')->nullable()->after('transferred_by');
            }
        });
    }

    public function down(): void
    {
        Schema::table('conversations', function (Blueprint $table) {
            if (Schema::hasColumn('conversations', 'transferred_by')) {
                $table->dropConstrainedForeignId('transferred_by');
            }
            if (Schema::hasColumn('conversations', 'transfer_reason')) {
                $table->dropColumn('transfer_reason');
            }
            if (Schema::hasColumn('conversations', 'transferred_at')) {
                $table->dropColumn('transferred_at');
            }
        });
    }
};
