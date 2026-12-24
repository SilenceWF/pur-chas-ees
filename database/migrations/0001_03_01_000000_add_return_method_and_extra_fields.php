<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_requests', function (Blueprint $table) {
            // Reimbursements: how the person gets the money back (a key of the return_methods list).
            $table->string('return_method')->nullable();
            // The company's own fields, each saved with the label it had, so old requests stay readable.
            $table->json('extra')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('purchase_requests', fn (Blueprint $table) => $table->dropColumn(['return_method', 'extra']));
    }
};
