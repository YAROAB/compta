<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Abonnements (loyer, salaires…) : échéances générées au brouillard chaque matin.
Schedule::command('compta:generer-recurrentes')->dailyAt('06:00');
