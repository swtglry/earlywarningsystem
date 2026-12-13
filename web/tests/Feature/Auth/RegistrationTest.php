<?php

namespace Tests\Feature\Auth;

use Tests\TestCase;

/**
 * Registrasi publik DINONAKTIFKAN (akun dibuat admin / seeder). Lihat routes/auth.php.
 */
class RegistrationTest extends TestCase
{
    public function test_registration_screen_is_disabled(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_new_users_cannot_register(): void
    {
        $this->post('/register', [
            'name' => 'Penyusup',
            'email' => 'penyusup@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertNotFound();

        $this->assertGuest();
    }
}
