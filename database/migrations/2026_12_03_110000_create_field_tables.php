<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('villages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'name']);
        });

        Schema::create('representatives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            // The app login of this representative, if they have one.
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('name');
            $table->string('phone', 32)->nullable();
            $table->text('address')->nullable();
            $table->text('notes')->nullable();
            // What the representative owed the business before using SuitFlow.
            $table->bigInteger('opening_balance')->default(0);
            // Set when commission rules exist (see commission_rules).
            $table->unsignedBigInteger('commission_rule_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'name']);
            $table->unique(['business_id', 'user_id']);
        });

        Schema::create('representative_villages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('representative_id')->constrained()->cascadeOnDelete();
            $table->foreignId('village_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['business_id', 'representative_id', 'village_id'], 'rep_village_unique');
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 32)->nullable();
            $table->text('address')->nullable();
            $table->unsignedBigInteger('village_id')->nullable();
            $table->unsignedBigInteger('representative_id')->nullable();
            // The most the customer may owe on credit (minor units); empty means no limit.
            $table->bigInteger('credit_limit')->nullable();
            // What the customer owed before using SuitFlow.
            $table->bigInteger('opening_balance')->default(0);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'name']);
            $table->index(['business_id', 'representative_id']);
            $table->index(['business_id', 'village_id']);
        });

        Schema::create('distributions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('representative_id');
            // issue (warehouse to representative) or return (back to the warehouse)
            $table->string('type', 10);
            $table->date('distributed_on');
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'representative_id', 'distributed_on']);
        });

        Schema::create('distribution_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('distribution_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('stock_item_id');
            $table->timestamps();

            $table->index(['business_id', 'distribution_id']);
            $table->index(['business_id', 'stock_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distribution_items');
        Schema::dropIfExists('distributions');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('representative_villages');
        Schema::dropIfExists('representatives');
        Schema::dropIfExists('villages');
    }
};
