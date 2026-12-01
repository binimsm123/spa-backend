<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['bookings', 'booking_requests'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->boolean('is_hidden')->default(false);
            });
        }
    }

    public function down(): void
    {
        foreach (['bookings', 'booking_requests'] as $table) {
            Schema::table($table, function (Blueprint $table): void {
                $table->dropColumn('is_hidden');
            });
        }
    }
};
