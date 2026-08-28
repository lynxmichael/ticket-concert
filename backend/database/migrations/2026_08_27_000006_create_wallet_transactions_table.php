<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->cascadeOnDelete();

            // sale | withdrawal | withdrawal_refund | refund | adjustment
            $table->string('type');
            $table->string('direction', 6);   // credit | debit
            $table->bigInteger('amount');     // toujours positif, le sens est porté par 'direction'
            $table->bigInteger('balance_after');

            // Traçabilité de la vente à l'origine du crédit.
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('withdrawal_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->string('description');
            // Détail du calcul (montant brut, taux et montant de commission…).
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index(['wallet_id', 'created_at']);
            // Idempotence : une commande ne peut créditer le portefeuille qu'une seule fois.
            $table->unique(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
