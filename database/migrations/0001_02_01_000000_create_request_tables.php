<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Money is stored in cents, quantities in thousandths, VAT rates in hundredths of a percent. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('export_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->unsignedInteger('requests_count')->default(0);
            $table->timestamps();
        });

        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->string('number')->nullable()->unique();
            $table->string('type', 20)->default('purchase');
            $table->foreignId('requester_id')->constrained('users');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('category')->nullable();
            $table->string('supplier');
            $table->date('needed_by')->nullable();
            $table->text('justification');
            $table->string('payment_method')->nullable();
            $table->text('notes')->nullable();
            $table->text('over_limit_reason')->nullable();
            // Which paper will come with it: "invoice" shows VAT on its own row, "receipt" does not.
            $table->string('document_type', 10)->default('invoice');
            $table->bigInteger('total_net')->default(0);
            $table->bigInteger('total_vat')->nullable();
            $table->bigInteger('total_gross')->default(0);
            $table->string('status', 20)->default('draft')->index();
            $table->json('steps')->nullable();
            $table->string('current_step')->nullable();
            $table->string('current_approver')->nullable()->index();
            $table->unsignedInteger('round')->default(0);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('step_started_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->foreignId('export_batch_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('request_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('description');
            $table->string('product_code')->nullable();
            $table->bigInteger('quantity');
            $table->bigInteger('unit_price');
            $table->string('monthly_consumption')->nullable();
            $table->unsignedInteger('vat_rate')->nullable();
            $table->bigInteger('net')->default(0);
            $table->bigInteger('vat')->nullable();
            $table->bigInteger('gross')->default(0);
        });

        // What happened to a request, in order. Signatures are the "approved" rows of the current round.
        Schema::create('request_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained();
            $table->unsignedInteger('round')->default(0);
            $table->string('action', 30);
            $table->string('step_key')->nullable();
            $table->text('comment')->nullable();
            $table->string('content_hash', 64)->nullable();
            $table->timestamp('created_at');
        });

        Schema::create('documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->string('kind', 10);
            $table->string('original_name');
            $table->string('path');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->string('sha256', 64)->index();
            $table->string('doc_number')->nullable();
            $table->date('doc_date')->nullable();
            $table->string('supplier_vat_number', 20)->nullable();
            $table->bigInteger('net')->nullable();
            $table->bigInteger('vat')->nullable();
            $table->bigInteger('gross')->nullable();
            $table->timestamps();
        });

        Schema::create('counters', function (Blueprint $table) {
            $table->string('key')->primary();
            $table->unsignedBigInteger('value')->default(0);
        });
    }

    public function down(): void
    {
        foreach (['counters', 'documents', 'request_events', 'request_lines', 'purchase_requests', 'export_batches'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
