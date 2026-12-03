<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // One row per physical suit.
        Schema::create('stock_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained();
            $table->string('barcode', 64);
            $table->bigInteger('cost_price')->default(0);
            $table->bigInteger('selling_price')->default(0);
            // in_warehouse, with_representative, sold, written_off, returned_to_supplier
            $table->string('status', 30)->default('in_warehouse');
            // Set while the suit is with a representative (no foreign key: the
            // representatives table comes later and the service enforces it).
            $table->unsignedBigInteger('representative_id')->nullable();
            $table->string('size', 30)->nullable();
            $table->string('color', 50)->nullable();
            $table->string('source', 20)->default('purchase');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->date('received_on')->nullable();
            $table->string('write_off_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'barcode']);
            $table->index(['business_id', 'status']);
            $table->index(['business_id', 'product_id', 'status']);
            $table->index(['business_id', 'representative_id', 'status']);
        });

        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('stock_item_id')->nullable();
            $table->unsignedBigInteger('fabric_id')->nullable();
            // received, issued, returned, sold, sale_returned, written_off,
            // supplier_returned, adjusted, fabric_in, fabric_out
            $table->string('type', 30);
            // Thousandths: 1000 for one suit.
            $table->bigInteger('quantity')->default(1000);
            $table->unsignedBigInteger('representative_id')->nullable();
            $table->string('reference_type', 40)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('note')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'stock_item_id']);
            $table->index(['business_id', 'fabric_id']);
            $table->index(['business_id', 'type', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_items');
    }
};
