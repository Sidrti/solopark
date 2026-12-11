<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('booking_checkouts', function (Blueprint $table) {
            $table->dateTime('hold_expires_at')->nullable();
            $table->timestamp('host_resend_at')->nullable();
            $table->index(['status', 'hold_expires_at']);
        });
    }

    public function down(): void
    {
        Schema::table('booking_checkouts', function (Blueprint $table) {
            $table->dropIndex(['status', 'hold_expires_at']);
            $table->dropColumn(['hold_expires_at', 'host_resend_at']);
        });
    }
};
