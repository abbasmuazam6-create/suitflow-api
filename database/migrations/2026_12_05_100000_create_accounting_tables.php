<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commission_rules', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            // percent: `value` is in hundredths of a percent (1000 = 10%);
            // fixed_per_suit: `value` is an amount in minor units per suit.
            $table->string('type', 24);
            $table->bigInteger('value');
            // on_sale: earned when the suit is sold; on_collection: earned as money comes in.
            $table->string('basis', 24)->default('on_sale');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'name']);
        });

        Schema::create('settlements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('representative_id');
            $table->date('settled_on');
            // Cash the representative handed over, and commission paid to them.
            $table->bigInteger('cash_received')->default(0);
            $table->bigInteger('commission_paid')->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'representative_id', 'settled_on']);
        });

        Schema::create('expenses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->date('expense_date');
            $table->string('category');
            $table->bigInteger('amount');
            $table->text('description')->nullable();
            $table->unsignedBigInteger('representative_id')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'expense_date']);
            $table->index(['business_id', 'category']);
        });
    }

    public function down(): void
    {
        foreach (['expenses', 'settlements', 'commission_rules'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
