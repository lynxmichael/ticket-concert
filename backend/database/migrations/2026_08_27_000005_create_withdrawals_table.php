<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('withdrawals', function (Blueprint $table) {
            $table->id();
            $table->string('reference')->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();

            $table->bigInteger('amount');
            $table->string('method')->default('mobile_money'); // mobile_money | bank | cash
            $table->string('account_name')->nullable();
            $table->string('account_number')->nullable();       // n° mobile money ou IBAN

            // pending -> approved -> paid, ou pending/approved -> rejected
            $table->string('status')->default('pending');
            $table->text('note')->nullable();                   // motif du refus / référence du virement

            $table->foreignId('processed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawals');
    }
};
