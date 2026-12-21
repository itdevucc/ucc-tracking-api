<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_raw_payloads', function (Blueprint $table) {
            $table->timestamp('bl_checked_at')->nullable();
            $table->index(['processing_status', 'bl_checked_at', 'id'], 'raw_pending_bls');
        });
    }

    public function down(): void
    {
        Schema::table('tracking_raw_payloads', function (Blueprint $table) {
            $table->dropIndex('raw_pending_bls');
            $table->dropColumn('bl_checked_at');
        });
    }
};
