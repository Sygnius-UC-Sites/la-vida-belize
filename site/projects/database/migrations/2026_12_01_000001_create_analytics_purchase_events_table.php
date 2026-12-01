<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('analytics_purchase_events', function (Blueprint $table) {
            $table->unsignedBigInteger('booking_id')->primary();
            $table->timestamp('created_at');
        });
    }
    public function down(): void { Schema::dropIfExists('analytics_purchase_events'); }
};
