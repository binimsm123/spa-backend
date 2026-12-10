<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_sms_recipients', function (Blueprint $table): void {
            $table->string('mobile_number', 16)->primary();
        });

        Schema::table('verification_codes', function (Blueprint $table): void {
            $table->string('sms_request_key', 64)->nullable()->unique();
            $table->string('sms_status', 16)->nullable();
            $table->unsignedInteger('sms_provider_code')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('verification_codes', function (Blueprint $table): void {
            $table->dropUnique(['sms_request_key']);
            $table->dropColumn(['sms_request_key', 'sms_status', 'sms_provider_code']);
        });

        Schema::dropIfExists('registration_sms_recipients');
    }
};
