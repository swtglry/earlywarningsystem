<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Prediksi risiko ketidakhadiran otomatis setiap Jumat 15:00 WITA (setelah absensi minggu itu terisi)
Schedule::command('ews:predict')
    ->weeklyOn(5, '15:00')
    ->timezone('Asia/Makassar')
    ->withoutOverlapping();
