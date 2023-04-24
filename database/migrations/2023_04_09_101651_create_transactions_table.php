<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('transactions', function (Blueprint $table) {
            $table->id();
            $table->uuid()->index();
            $table->uuid('merchant_uuid')->index();
            $table->integer('status');
            $table->integer('amount')->comment('Amount is converted to smallest currency unit e.g N100 is N10000');
            $table->string('reference')->unique()->index();
            $table->string('identifier_ref')->nullable()->comment("Identifier used by provider to track transactions");
            $table->string('merchant_reference')->index()->comment("Reference provided by the client/merchant");
            $table->string('bin');
            $table->string('last4');
            $table->string('expiry_month');
            $table->string('expiry_year');
            $table->string('authorization_token')->nullable()->comment("This card can be charged in the future by using this token");
            $table->json('metadata');
            $table->json('local_metadata')->nullable()->comment("To store extra information particular a transaction type");
            $table->string('provider');
            $table->string('transaction_type');
            $table->string('requires_confirmation')->default(false);
            $table->string('error_message')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('transactions');
    }
};
