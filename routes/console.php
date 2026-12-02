<?php

use App\Models\PollSession;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Kommandot kommer från bomander/boma-laravel och gallrar även eventkvitton
// äldre än BOMA_AUTH_EVENT_RECEIPT_RETENTION_DAYS (minst 90 dagar). Det körs
// oavsett om mottagaren är påslagen (boma.identity_events.schedule är false).
Schedule::command('identity-events:purge-quarantine')
    ->dailyAt('03:25')
    ->withoutOverlapping();

Artisan::command('sessions:close-stale', function () {
    $closed = PollSession::closeStale();
    $this->info("Avslutade {$closed} glömda omgångar.");
})->purpose('Avsluta omgångar som har pågått längre än en skoldag');

Schedule::command('sessions:close-stale')
    ->hourly()
    ->withoutOverlapping();
