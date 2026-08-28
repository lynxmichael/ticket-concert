# Dépendances à installer

Après avoir créé le projet Laravel (voir README.md racine), exécutez :

```bash
composer require laravel/sanctum barryvdh/laravel-dompdf simplesoftwareio/simple-qrcode guzzlehttp/guzzle
```

Puis activez les routes API + Sanctum (Laravel 11+) :

```bash
php artisan install:api
```
