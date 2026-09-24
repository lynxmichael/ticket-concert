<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rattache un agent de contrôle à l'artiste qui l'a créé.
 *
 * Jusqu'ici le rôle « staff » n'était rattaché à personne, et CheckinController
 * laissait donc passer n'importe quel agent sur les billets de n'importe quel
 * artiste. Cette colonne est ce qui rend le cloisonnement possible.
 *
 * nullOnDelete : si un compte artiste est supprimé, ses agents ne disparaissent
 * pas en cascade — ils se retrouvent sans rattachement, donc sans droit de scan
 * (User::artistScopeId() renvoie alors un périmètre vide). Refus par défaut.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'parent_user_id')) {
                $table->foreignId('parent_user_id')
                    ->nullable()
                    ->after('role')
                    ->constrained('users')
                    ->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'parent_user_id')) {
                $table->dropForeign(['parent_user_id']);
                $table->dropColumn('parent_user_id');
            }
        });
    }
};
