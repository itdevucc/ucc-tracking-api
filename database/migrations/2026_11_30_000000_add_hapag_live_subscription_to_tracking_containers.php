<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_containers', function (Blueprint $table) {
            $table->string('hapag_live_subscription_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tracking_containers', function (Blueprint $table) {
            $table->dropColumn('hapag_live_subscription_id');
        });
    }
};
