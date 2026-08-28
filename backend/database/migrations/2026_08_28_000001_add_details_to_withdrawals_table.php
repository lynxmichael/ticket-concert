<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `method` accueille désormais l'opérateur précis (orange_money, mtn_momo,
 * moov_money, wave, card, bank, cash) au lieu du générique 'mobile_money'.
 * La colonne étant déjà une chaîne libre, rien à changer de ce côté.
 *
 * On ajoute `details` pour les informations propres à chaque moyen : réseau et
 * banque émettrice pour une carte, nom de banque et BIC pour un virement. Un
 * JSON évite d'ajouter une colonne par opérateur.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawals', function (Blueprint $table) {
            if (! Schema::hasColumn('withdrawals', 'details')) {
                $table->json('details')->nullable()->after('account_number');
            }
        });
    }

    public function down(): void
    {
        Schema::table('withdrawals', function (Blueprint $table) {
            if (Schema::hasColumn('withdrawals', 'details')) {
                $table->dropColumn('details');
            }
        });
    }
};
