<?php

use App\Domain\Publisher;
use App\Domain\Warning;
use Illuminate\Support\Facades\Schedule;

Schedule::call([Publisher::class, 'run'])->name('demo-publish')->everyMinute()->withoutOverlapping();
Schedule::call([Warning::class, 'run'])->name('demo-alert')->everyMinute()->withoutOverlapping();
