<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // Nom de scène affiché sur les billets / le site public.
            $table->string('stage_name')->nullable()->after('name');
            $table->string('phone')->nullable()->after('email');
            // Un compte suspendu ne peut plus se connecter ni utiliser ses jetons existants.
            $table->boolean('is_active')->default(true)->after('role');
            // Commission plateforme retenue sur chaque vente de cet artiste (en %).
            $table->unsignedTinyInteger('commission_rate')->default(10)->after('is_active');
            $table->timestamp('last_login_at')->nullable()->after('commission_rate');

            $table->index('role');
        });

        // Les comptes existants avaient le rôle 'admin' : ils deviennent 'superadmin'.
        DB::table('users')->where('role', 'admin')->update(['role' => 'superadmin']);
    }

    public function down(): void
    {
        DB::table('users')->where('role', 'superadmin')->update(['role' => 'admin']);

        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['role']);
            $table->dropColumn([
                'stage_name', 'phone', 'is_active', 'commission_rate', 'last_login_at',
            ]);
        });
    }
};
