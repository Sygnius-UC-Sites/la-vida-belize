<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('property_galleries', function (Blueprint $table) {
            $table->string('source_pms', 30)->nullable();
            $table->char('source_key', 64)->nullable();
            $table->unique(['property_id', 'source_key'], 'property_gallery_source_unique');
        });
        Schema::table('pms_images', function (Blueprint $table) {
            $table->string('source_image_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('property_galleries', function (Blueprint $table) {
            $table->dropUnique('property_gallery_source_unique');
            $table->dropColumn(['source_pms', 'source_key']);
        });
        Schema::table('pms_images', function (Blueprint $table) {
            $table->dropColumn('source_image_id');
        });
    }
};
