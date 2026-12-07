<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_checkouts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('parking_spot_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('host_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('payment_intent_id')->nullable()->unique();
            $table->unsignedInteger('amount_cents');
            $table->unsignedInteger('session_count');
            $table->boolean('starts_on_confirmation')->default(false);
            $table->string('status');
            $table->dateTime('expires_at');
            $table->timestamp('authorized_at')->nullable();
            $table->string('release_reason')->nullable();
            $table->string('sms_message_id')->nullable();
            $table->boolean('sms_failed')->default(false);
            $table->timestamp('host_emailed_at')->nullable();
            $table->timestamp('driver_emailed_at')->nullable();
            $table->timestamp('host_receipt_emailed_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'expires_at']);
        });

        Schema::table('bookings', function (Blueprint $table) {
            $table->foreignUuid('booking_checkout_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('booking_checkout_id');
        });

        Schema::dropIfExists('booking_checkouts');
    }
};
