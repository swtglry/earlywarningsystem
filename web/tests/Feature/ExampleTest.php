<?php

namespace Tests\Feature;

use Tests\TestCase;

class ExampleTest extends TestCase
{
    public function test_halaman_awal_mengarahkan_ke_login_atau_dashboard(): void
    {
        $response = $this->get('/');

        $response->assertStatus(302);
    }
}
