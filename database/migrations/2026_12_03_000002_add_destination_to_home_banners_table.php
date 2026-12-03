<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('home_banners', function (Blueprint $table): void {
            $table->text('redirect_url')->nullable()->change();
            $table->string('destination_module', 20)->default('external');
            $table->string('destination_reference')->nullable();
        });
    }

    public function down(): void
    {
        DB::table('home_banners')->whereNull('redirect_url')->update(['redirect_url' => '']);

        Schema::table('home_banners', function (Blueprint $table): void {
            $table->text('redirect_url')->nullable(false)->change();
            $table->dropColumn(['destination_module', 'destination_reference']);
        });
    }
};
