<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            // Par défaut sur un rôle NON privilégié : 'role' est mass-assignable sur le modèle
            // User (voir app/Models/User.php), donc un défaut à 'admin' ferait de tout compte créé
            // sans préciser explicitement le rôle un administrateur (fail-open). Le seeder positionne
            // explicitement 'admin' pour le compte back-office ; toute création future de compte doit
            // faire de même en toute connaissance de cause.
            $table->string('role')->default('staff');
            $table->rememberToken();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('users');
    }
};
