<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('gms:process-subscriptions')
    ->everyMinute()
    ->withoutOverlapping(10);
