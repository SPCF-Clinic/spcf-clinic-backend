<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\Bed;

class BedSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $beds = 6; // Number of beds to seed

        for ($i = 1; $i <= $beds; $i++) {
            Bed::firstOrCreate([
                'bed_number' => 'Bed ' . str_pad($i, 2, '0', STR_PAD_LEFT),
                'status' => 'Empty',
            ]);
        }
    }
}
