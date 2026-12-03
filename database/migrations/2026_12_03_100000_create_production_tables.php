<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The steps a suit goes through. Each business sets up its own.
        Schema::create('production_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('is_quality_check')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['business_id', 'position']);
        });

        Schema::create('production_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->string('code', 30);
            $table->foreignId('product_id')->constrained();
            $table->unsignedInteger('planned_quantity');
            // open, completed, cancelled
            $table->string('status', 20)->default('open');
            $table->date('started_on');
            $table->date('completed_on')->nullable();
            $table->unsignedInteger('good_quantity')->nullable();
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['business_id', 'code']);
            $table->index(['business_id', 'status']);
        });

        Schema::create('batch_fabric_issues', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('production_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('fabric_id')->constrained();
            // Thousandths of the fabric unit.
            $table->bigInteger('quantity');
            $table->bigInteger('unit_cost');
            $table->bigInteger('cost');
            $table->timestamps();

            $table->index(['business_id', 'production_batch_id']);
        });

        Schema::create('batch_stage_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_id')->constrained()->cascadeOnDelete();
            $table->foreignId('production_batch_id')->constrained()->cascadeOnDelete();
            $table->foreignId('production_stage_id')->constrained();
            $table->unsignedInteger('quantity_in');
            $table->unsignedInteger('quantity_out');
            $table->unsignedInteger('rejected')->default(0);
            // A worker or an outside workshop.
            $table->string('worker_name')->nullable();
            $table->bigInteger('cost')->default(0);
            $table->date('done_on');
            $table->string('note')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['business_id', 'production_batch_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('batch_stage_entries');
        Schema::dropIfExists('batch_fabric_issues');
        Schema::dropIfExists('production_batches');
        Schema::dropIfExists('production_stages');
    }
};
