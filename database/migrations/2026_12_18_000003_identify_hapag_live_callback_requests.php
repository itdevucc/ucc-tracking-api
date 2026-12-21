<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {

        Schema::table('hapag_live_callback_requests', function (Blueprint $table) {

            // Historical snapshot, preserved if the operational subscription is removed.
            $table->unsignedBigInteger('tracking_shipment_id')->nullable();

            $table->unsignedBigInteger('tracking_container_id')->nullable();

            $table->string('booking_reference', 100)->nullable();

            $table->string('equipment_reference', 20)->nullable();

            $table->string('token_status', 32)->nullable();

            $table->index(['booking_reference', 'equipment_reference'], 'hl_callback_booking_equipment');

        });

    }

    public function down(): void
    {

        Schema::table('hapag_live_callback_requests', function (Blueprint $table) {

            $table->dropIndex('hl_callback_booking_equipment');

            $table->dropColumn(['tracking_shipment_id', 'tracking_container_id', 'booking_reference', 'equipment_reference', 'token_status']);

        });

    }
};
