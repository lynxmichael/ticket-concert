<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();

            // Montants en entiers (XOF n'a pas de centimes). bigInteger signé :
            // un solde ne doit jamais devenir négatif, mais on préfère détecter
            // une anomalie plutôt que la masquer par un underflow "unsigned".
            $table->bigInteger('balance')->default(0);          // disponible
            $table->bigInteger('pending_balance')->default(0);  // retraits demandés, en cours
            $table->bigInteger('total_earned')->default(0);     // cumul des ventes nettes
            $table->bigInteger('total_withdrawn')->default(0);  // cumul effectivement payé

            $table->string('currency', 3)->default('XOF');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
