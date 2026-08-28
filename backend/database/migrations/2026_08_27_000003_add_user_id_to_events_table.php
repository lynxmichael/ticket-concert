<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            // Propriétaire de l'événement : l'artiste. Nullable pour ne pas casser
            // les événements déjà créés avant l'introduction des comptes artistes ;
            // le superadmin peut les réaffecter depuis le back-office.
            $table->foreignId('user_id')->nullable()->after('id')
                ->constrained('users')->nullOnDelete();

            $table->index(['user_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['user_id', 'status']);
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
