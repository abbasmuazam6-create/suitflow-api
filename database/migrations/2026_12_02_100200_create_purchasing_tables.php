<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained();
            // fabric or finished
            $table->string('kind', 20);
            $table->string('reference', 100)->nullable();
            $table->date('purchased_on');
            $table->bigInteger('total')->default(0);
            $table->bigInteger('paid')->default(0);
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'supplier_id', 'purchased_on']);
            $table->index(['business_id', 'purchased_on']);
        });

        Schema::create('purchase_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fabric_id')->nullable()->constrained();
            $table->foreignId('product_id')->nullable()->constrained();
            // Thousandths.
            $table->bigInteger('quantity');
            $table->bigInteger('unit_cost');
            $table->bigInteger('line_total');
            $table->bigInteger('selling_price')->nullable();
            $table->string('size', 30)->nullable();
            $table->string('color', 50)->nullable();
            $table->timestamps();

            $table->index(['business_id', 'purchase_id']);
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained();
            $table->unsignedBigInteger('purchase_id')->nullable();
            $table->bigInteger('amount');
            $table->date('paid_on');
            $table->string('method', 30)->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'supplier_id', 'paid_on']);
        });

        Schema::create('supplier_returns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_id')->constrained();
            $table->date('returned_on');
            // Credit given by the supplier (minor units).
            $table->bigInteger('amount')->default(0);
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'supplier_id', 'returned_on']);
        });

        Schema::create('supplier_return_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_return_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('stock_item_id')->nullable();
            $table->unsignedBigInteger('fabric_id')->nullable();
            $table->bigInteger('quantity')->default(1000);
            $table->bigInteger('amount')->default(0);
            $table->timestamps();

            $table->index(['business_id', 'supplier_return_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_return_items');
        Schema::dropIfExists('supplier_returns');
        Schema::dropIfExists('supplier_payments');
        Schema::dropIfExists('purchase_items');
        Schema::dropIfExists('purchases');
    }
};
