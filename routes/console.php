<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The vault is the source of truth: pull it in regularly so a note saved in
// Obsidian shows up on the site without anyone running a command. A full sync
// takes a second or two, but `withoutOverlapping` keeps a slow run from
// stacking on the next tick and clearing `content/` under a live request.
Schedule::command('notes:sync')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
