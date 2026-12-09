<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_checkouts', function (Blueprint $table) {
            $table->date('last_parking_date')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('booking_checkouts', function (Blueprint $table) {
            $table->dropColumn('last_parking_date');
        });
    }
};
