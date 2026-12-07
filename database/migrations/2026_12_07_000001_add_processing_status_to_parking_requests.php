<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parking_requests', function (Blueprint $table) {
            $table->boolean('is_processed')->default(false)->index();
        });
    }

    public function down(): void
    {
        Schema::table('parking_requests', function (Blueprint $table) {
            $table->dropIndex(['is_processed']);
            $table->dropColumn('is_processed');
        });
    }
};
