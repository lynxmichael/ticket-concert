# Modification à apporter à `bootstrap/app.php`

Le projet Laravel fraîchement créé génère un `bootstrap/app.php` minimal. Ajoutez-y
l'alias du middleware admin, comme ceci :

```php
<?php

use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'is_admin' => EnsureUserIsAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();
```

(Si `php artisan install:api` n'a pas encore créé `routes/api.php` dans le routing, la commande s'en charge automatiquement.)
