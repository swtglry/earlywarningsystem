<?php

return [
    // Flask API (layanan prediksi Random Forest)
    'flask_url' => rtrim(env('FLASK_URL', 'http://127.0.0.1:5000'), '/'),
    'flask_key' => env('FLASK_API_KEY', ''),
    'flask_timeout' => (int) env('FLASK_TIMEOUT', 120),

    // Telegram Bot (kosongkan token untuk menonaktifkan pengiriman Telegram)
    'telegram_token' => env('TELEGRAM_BOT_TOKEN', ''),

    // Jumlah maksimum nama siswa pada satu pesan ringkasan
    'max_list' => 15,
];
