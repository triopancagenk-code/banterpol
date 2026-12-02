<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (!Schema::hasColumn('bills', 'bill_type')) {
            Schema::table('bills', function (Blueprint $table) {
                $table->string('bill_type', 30)->default('monthly')->after('bill_number')->index();
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('bills', 'bill_type')) {
            Schema::table('bills', function (Blueprint $table) {
                $table->dropIndex(['bill_type']);
                $table->dropColumn('bill_type');
            });
        }
    }
};
