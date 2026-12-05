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
        if (! Schema::hasColumn('slots', 'lokasi')) {
            return;
        }

        Schema::table('slots', function (Blueprint $table) {
            $table->dropColumn('lokasi');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (Schema::hasColumn('slots', 'lokasi')) {
            return;
        }

        Schema::table('slots', function (Blueprint $table) {
            $table->string('lokasi', 50)->nullable()->after('status_slot');
        });
    }
};
