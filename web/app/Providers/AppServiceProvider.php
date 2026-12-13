<?php

namespace App\Providers;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        // Email reset kata sandi berbahasa Indonesia
        ResetPassword::toMailUsing(function (object $notifiable, string $token) {
            $url = url(route('password.reset', [
                'token' => $token,
                'email' => $notifiable->getEmailForPasswordReset(),
            ], false));
            $menit = config('auth.passwords.' . config('auth.defaults.passwords') . '.expire');

            return (new MailMessage)
                ->subject('Atur ulang kata sandi - EWS Kehadiran')
                ->greeting('Halo, ' . $notifiable->name . '!')
                ->line('Kami menerima permintaan untuk mengatur ulang kata sandi akun Anda di EWS Kehadiran SMK Negeri 6 Manado.')
                ->action('Atur Ulang Kata Sandi', $url)
                ->line("Tautan ini berlaku {$menit} menit.")
                ->line('Jika Anda tidak merasa meminta ini, abaikan email ini. Kata sandi Anda tidak berubah.')
                ->salutation('Salam, EWS Kehadiran');
        });
    }
}
