<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hapag_live_callback_requests', function (Blueprint $table) {
            $table->dateTime('reprocessed_at')->nullable();
            $table->string('reprocess_result', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('hapag_live_callback_requests', function (Blueprint $table) {
            $table->dropColumn(['reprocessed_at', 'reprocess_result']);
        });
    }
};
