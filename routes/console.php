<?php

use Illuminate\Support\Facades\Schedule;

// Approvers of requests that have waited a day are reminded on working mornings.
Schedule::command('requests:remind')->weekdays()->dailyAt('08:40')->timezone('Europe/Athens')->withoutOverlapping();

// Retention periods (docs/PRIVACY.md).
Schedule::command('privacy:prune')->dailyAt('01:45')->withoutOverlapping();

// Nightly Microsoft 365 directory sync (does nothing until switched on in Admin → Settings).
Schedule::command('entra:sync')->dailyAt('02:15')->withoutOverlapping();
