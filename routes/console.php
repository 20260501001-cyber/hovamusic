<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('hova:purge-uploads')->hourly()->withoutOverlapping();
Schedule::command('hova:spotify-track')->dailyAt('06:00')->timezone(config('hova.display_timezone'))->withoutOverlapping();
Schedule::command('hova:subscriptions')->dailyAt('09:00')->timezone(config('hova.display_timezone'))->withoutOverlapping();
Schedule::command('hova:instagram-sync')->hourly()->withoutOverlapping();
Schedule::command('hova:release-notify')->hourly()->withoutOverlapping();
Schedule::command('hova:label-playlists')->everySixHours()->withoutOverlapping();
Schedule::command('hova:pitch-reminders')->dailyAt('10:00')->timezone(config('hova.display_timezone'))->withoutOverlapping();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('hova:backup')->dailyAt('03:30')->timezone(config('hova.display_timezone'))->withoutOverlapping()->onOneServer();
