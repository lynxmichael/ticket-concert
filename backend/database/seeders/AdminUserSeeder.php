<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Crée le compte superadmin. Mot de passe jamais codé en dur : soit fourni via
 * ADMIN_PASSWORD, soit généré aléatoirement et affiché une seule fois.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production') && ! env('ADMIN_PASSWORD')) {
            $this->command->error(
                'AdminUserSeeder : refus de créer/mettre à jour le compte superadmin en production sans '.
                'ADMIN_PASSWORD explicite dans l\'environnement. Définissez ADMIN_EMAIL/ADMIN_PASSWORD '.
                'puis relancez, ou créez le compte manuellement.'
            );

            return;
        }

        $email = env('ADMIN_EMAIL', 'admin@concert-ticket.local');
        $password = env('ADMIN_PASSWORD');
        $generated = false;

        if (! $password) {
            $password = Str::password(16);
            $generated = true;
        }

        User::updateOrCreate(
            ['email' => $email],
            [
                'name' => 'Super administrateur',
                'password' => $password, // le cast 'hashed' du modèle User le hache automatiquement
                'role' => User::ROLE_SUPERADMIN,
                'is_active' => true,
            ]
        );

        if ($generated) {
            $this->command->warn("Superadmin créé : {$email} / {$password}  -> notez ce mot de passe généré, il ne sera plus affiché, changez-le après la première connexion.");
        } else {
            $this->command->info("Superadmin créé/mis à jour : {$email} (mot de passe fourni via ADMIN_PASSWORD).");
        }
    }
}
