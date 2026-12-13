<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TelegramSetup extends Command
{
    protected $signature = 'ews:telegram {email : Email akun pengguna} {chat_id? : Chat ID Telegram (bila diisi, disimpan)}';

    protected $description = 'Hubungkan akun pengguna dengan chat Telegram dan kirim pesan uji';

    public function handle(): int
    {
        $user = User::where('email', $this->argument('email'))->first();
        if (! $user) {
            $this->error('Pengguna tidak ditemukan.');
            return self::FAILURE;
        }

        if ($chat = $this->argument('chat_id')) {
            $user->telegram_chat_id = $chat;
            $user->save();
            $this->info("telegram_chat_id {$user->email} disimpan: {$chat}");
        }

        $token = config('ews.telegram_token');
        if (! $token) {
            $this->error('TELEGRAM_BOT_TOKEN belum diisi di .env (lalu jalankan: php artisan config:clear).');
            return self::FAILURE;
        }
        if (! $user->telegram_chat_id) {
            $this->error('Pengguna belum punya telegram_chat_id. Jalankan lagi dengan argumen chat_id.');
            return self::FAILURE;
        }

        $res = Http::timeout(15)->asForm()->post("https://api.telegram.org/bot{$token}/sendMessage", [
            'chat_id' => $user->telegram_chat_id,
            'text' => "Tes EWS Kehadiran: halo {$user->name}, Telegram Anda sudah terhubung.",
        ]);

        if ($res->successful() && $res->json('ok')) {
            $this->info('Pesan uji terkirim. Cek Telegram Anda.');
            return self::SUCCESS;
        }

        $this->error('Gagal: ' . $res->body());
        return self::FAILURE;
    }
}
