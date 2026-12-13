<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            ClassSeeder::class,
            StudentSeeder::class,
            HolidaySeeder::class,
            AttendanceSeeder::class,
            UserSeeder::class,
        ]);
    }
}
