<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Libère automatiquement le stock des commandes non payées après 30 minutes.
Schedule::command('orders:release-expired')->everyFiveMinutes();
