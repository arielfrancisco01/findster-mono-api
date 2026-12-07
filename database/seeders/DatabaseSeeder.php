<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            MunicipalitySeeder::class,
            DocumentTypeSeeder::class,
        ]);

        // Conta de administração apenas em desenvolvimento local. Nunca é criada em produção.
        if (app()->environment('local')) {
            User::updateOrCreate(['email' => 'admin@findster.ao'], [
                'name' => 'Administrador Findster',
                'password' => 'Admin12345',
                'role' => UserRole::Administrador,
                'is_active' => true,
            ]);
        }
    }
}
