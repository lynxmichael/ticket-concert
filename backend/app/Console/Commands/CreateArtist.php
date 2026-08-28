<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Dépannage : créer un compte artiste sans passer par l'interface
 * (php artisan artist:create "Nom" email@exemple.ci --commission=15).
 */
class CreateArtist extends Command
{
    protected $signature = 'artist:create
                            {name : Nom complet de l\'artiste}
                            {email : Adresse email de connexion}
                            {--stage-name= : Nom de scène affiché sur les billets}
                            {--phone= : Numéro de téléphone (mobile money)}
                            {--password= : Mot de passe (généré si absent)}
                            {--commission=10 : Commission plateforme en %}';

    protected $description = 'Crée un compte artiste avec son portefeuille';

    public function handle(): int
    {
        $password = $this->option('password') ?: Str::password(12);

        $validator = Validator::make([
            'name' => $this->argument('name'),
            'email' => $this->argument('email'),
            'password' => $password,
            'commission' => (int) $this->option('commission'),
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'commission' => ['required', 'integer', 'min:0', 'max:100'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $artist = User::create([
            'name' => $this->argument('name'),
            'stage_name' => $this->option('stage-name'),
            'email' => $this->argument('email'),
            'phone' => $this->option('phone'),
            'password' => $password,
            'role' => User::ROLE_ARTIST,
            'is_active' => true,
            'commission_rate' => (int) $this->option('commission'),
        ]);

        $artist->walletOrCreate();

        $this->info("Artiste créé : {$artist->email}");
        $this->warn("Mot de passe : {$password}");
        $this->line('Portefeuille initialisé à 0 FCFA.');

        return self::SUCCESS;
    }
}
