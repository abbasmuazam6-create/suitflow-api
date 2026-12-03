<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            // Made by the app on the phone so a retried upload is not saved twice.
            $table->string('client_uuid', 64)->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('representative_id')->nullable();
            $table->date('sold_on');
            $table->string('payment_type', 16);
            $table->bigInteger('subtotal');
            $table->bigInteger('discount')->default(0);
            $table->bigInteger('total');
            // Paid at the time of sale; the rest is owed by the customer.
            $table->bigInteger('paid')->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'sold_on']);
            $table->index(['business_id', 'customer_id']);
            $table->index(['business_id', 'representative_id', 'sold_on']);
        });

        Schema::create('sale_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('stock_item_id');
            $table->bigInteger('price');
            $table->bigInteger('cost_price')->default(0);
            $table->boolean('returned')->default(false);
            $table->timestamps();

            $table->index(['business_id', 'sale_id']);
            $table->index(['business_id', 'stock_item_id']);
        });

        Schema::create('sale_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('client_uuid', 64)->nullable();
            $table->unsignedBigInteger('sale_id');
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('representative_id')->nullable();
            $table->date('returned_on');
            // Value of the suits taken back, and how much of it was paid out in cash.
            $table->bigInteger('credit_amount');
            $table->bigInteger('refund_amount')->default(0);
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'sale_id']);
            $table->index(['business_id', 'customer_id']);
        });

        Schema::create('sale_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('sale_return_id');
            $table->unsignedBigInteger('sale_item_id');
            $table->timestamps();

            $table->index(['business_id', 'sale_return_id']);
        });

        Schema::create('recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('client_uuid', 64)->nullable();
            $table->unsignedBigInteger('customer_id');
            $table->unsignedBigInteger('representative_id')->nullable();
            $table->bigInteger('amount');
            $table->date('received_on');
            $table->text('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'client_uuid']);
            $table->index(['business_id', 'customer_id']);
            $table->index(['business_id', 'representative_id', 'received_on']);
        });
    }

    public function down(): void
    {
        foreach (['recoveries', 'sale_return_items', 'sale_returns', 'sale_items', 'sales'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
