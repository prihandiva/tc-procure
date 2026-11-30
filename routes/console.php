<?php

use Illuminate\Support\Facades\Schedule;

Schedule::command('tcprocure:send-reminders')
    ->dailyAt('08:00')
    ->timezone('Asia/Jakarta');
