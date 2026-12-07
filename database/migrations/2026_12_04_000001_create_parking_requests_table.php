<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('parking_setup_pending')->default(false);
        });

        Schema::create('parking_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->json('details');
            $table->boolean('email_verified_at_submission')->default(false);
            $table->timestamp('team_notified_at')->nullable();
            $table->timestamp('driver_notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parking_requests');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('parking_setup_pending');
        });
    }
};
