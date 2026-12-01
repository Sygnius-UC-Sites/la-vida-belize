<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('cms', 'brad_content')) {
            Schema::table('cms', fn (Blueprint $table) => $table->longText('brad_content')->nullable());
        }
    }
    public function down(): void
    {
        Schema::table('cms', fn (Blueprint $table) => $table->dropColumn('brad_content'));
    }
};
