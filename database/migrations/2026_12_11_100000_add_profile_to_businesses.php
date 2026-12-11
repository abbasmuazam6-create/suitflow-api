<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->string('email')->nullable()->after('phone');
            $table->string('city')->nullable()->after('address');
            $table->string('tax_number', 60)->nullable()->after('city');
            $table->string('footer_note', 500)->nullable()->after('tax_number');
            $table->string('logo_path')->nullable()->after('footer_note');
            $table->timestamp('logo_updated_at')->nullable()->after('logo_path');
        });
    }

    public function down(): void
    {
        Schema::table('businesses', function (Blueprint $table) {
            $table->dropColumn(['email', 'city', 'tax_number', 'footer_note', 'logo_path', 'logo_updated_at']);
        });
    }
};
