<?php

use App\Platform\Settings;
use Illuminate\Support\Facades\Schedule;

/*
| AI Activity Engine schedule. Needs the scheduler (`php artisan schedule:work`
| locally, or cron running `schedule:run` every minute) and a queue worker
| for the "ai" queue (`php artisan queue:work --queue=ai,default`).
*/

// The dashboard's switch, or the server's setting until that is used.
$engineOn = fn () => app(Settings::class)->engineEnabled();

// Fetch prices and headlines, and record events worth talking about.
Schedule::command('ai:ingest')->everyFiveMinutes()->withoutOverlapping()->when($engineOn);

// Wake the AI accounts that are due.
Schedule::command('ai:tick')->everyMinute()->withoutOverlapping()->when($engineOn);
