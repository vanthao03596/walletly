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
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->string('holder_type');
            $table->unsignedBigInteger('holder_id');
            $table->string('name')->default('default');
            $table->string('currency', 3)->default('USD');
            $table->unsignedTinyInteger('decimal_places')->default(2);
            $table->bigInteger('balance')->default(0);
            $table->bigInteger('held_amount')->default(0);
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->unique(['holder_type', 'holder_id', 'name']);
            $table->index(['holder_type', 'holder_id']);
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained('wallets')->cascadeOnDelete();
            $table->string('type'); // deposit, withdraw, transfer_in, transfer_out, hold, confirm, cancel
            $table->string('status')->default('completed'); // pending, completed, cancelled
            $table->bigInteger('amount');
            $table->bigInteger('balance_before');
            $table->bigInteger('balance_after');

            // Reference morphs for linking to external models (Order, Payment, etc.)
            $table->string('reference_type')->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_string')->nullable(); // Alternative string reference

            // Additional context
            $table->string('description')->nullable();
            $table->json('meta')->nullable();

            // Related transaction (for transfers: links in/out transactions)
            $table->foreignId('related_transaction_id')
                ->nullable()
                ->constrained('wallet_transactions')
                ->nullOnDelete();

            // Who performed the operation (user ID)
            $table->unsignedBigInteger('performed_by')->nullable();

            // Hold expiration
            $table->timestamp('expires_at')->nullable();

            $table->timestamps();

            // Indexes for common queries
            $table->index(['wallet_id', 'created_at']);
            $table->index('type');
            $table->index('status');
            $table->index(['reference_type', 'reference_id']);
            $table->index('expires_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
    }
};
