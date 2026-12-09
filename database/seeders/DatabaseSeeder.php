<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

/**
 * Seeder principal (RNF-10): administrador inicial y datos de demostración.
 *
 * El seeder de carga (RNF-04) NO se llama aquí: se ejecuta a mano con
 * «php artisan db:seed --class=PerformanceSeeder».
 */
class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $this->call([
            AdminUserSeeder::class,
            DemoSeeder::class,
        ]);
    }
}
