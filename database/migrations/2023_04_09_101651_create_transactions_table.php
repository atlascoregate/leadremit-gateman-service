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
            $table->unsignedBigInteger('merchant_id')->index();
            $table->uuid('parent_uuid')->nullable()->index()->comment("For refund transactions only");
            $table->string('reference')->unique()->comment("Reference used by DCR to make request to other services");
            $table->string('merchant_reference')->index()->comment("Reference provided by the client/merchant");
            $table->string('identifier_ref')->nullable()->comment("Identifier used by provider to track transactions");
            $table->integer('status');
            $table->string('type');
            $table->integer('amount')->comment('Amount is converted to smallest currency unit e.g N100 is N10000');
            $table->string('bin')->nullable();
            $table->string('last4')->nullable();
            $table->string('expiry_month')->nullable();
            $table->string('expiry_year')->nullable();
            $table->string('card_issuer')->nullable();
            $table->string('card_brand')->nullable();
            $table->string('card_type')->nullable();
            $table->string('card_country_code')->nullable();
            $table->string('authorization_token')->nullable()->comment("This card can be charged in the future by using this token");
            $table->string('narration')->nullable();
            $table->json('metadata');
            $table->json('local_metadata')->nullable()->comment("Store extra information particular a transaction type");
            $table->string('provider');
            $table->boolean('requires_otp_confirmation')->default(false);
            $table->boolean('requires_pin')->default(false);
            $table->boolean('has_refund')->default(false);
            $table->string('gateway_message')->nullable();
            $table->string('environment');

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
