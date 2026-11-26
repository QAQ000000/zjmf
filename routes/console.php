<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('zjmf:cron')->everyMinute()->withoutOverlapping();
