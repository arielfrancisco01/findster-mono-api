<?php

namespace Database\Seeders;

use App\Models\Municipality;
use Illuminate\Database\Seeder;

class MunicipalitySeeder extends Seeder
{
    public function run(): void
    {
        $names = [
            'Ingombota', 'Maianga', 'Rangel', 'Sambizanga', 'Cazenga',
            'Viana', 'Talatona', 'Belas', 'Cacuaco', 'Kilamba Kiaxi',
        ];

        foreach ($names as $name) {
            Municipality::updateOrCreate(['name' => $name], ['is_active' => true]);
        }
    }
}
