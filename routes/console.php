<?php

use App\Jobs\RegistrarLatidoCola;
use Illuminate\Support\Facades\Schedule;

Schedule::job(new RegistrarLatidoCola)->everyMinute();
