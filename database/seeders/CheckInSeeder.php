<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Models\{
    CheckIn,
    User
};

class CheckInSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $users = User::role('Student')->get();
        foreach ($users as $user) {
            for ($i = 0; $i < rand(1, 3); $i++) {
                $this->createCheckIn($user);
            }
        }
    }

    private function createCheckIn(User $user)
    {
        $status = fake()->boolean(50) ? 'Checked Out' : 'Checked In';
        CheckIn::firstOrCreate([
            'user_id' => $user->id,
            'bed_id' => fake()->numberBetween(1, 6),
            'current_bed_id' => fake()->boolean(70) ? fake()->numberBetween(1, 6) : null,
            'reason_for_visit' => fake()->randomElement(['Headache', 'Fever', 'Stomach Ache', 'Injury', 'Routine Checkup']),
            'check_in_time' => now()->subDays(rand(1, 30)),
            'check_out_time' => $status === 'Checked Out' ? now()->subDays(rand(1, 30))->addHours(rand(1, 5)) : null,
            'status' => $status,
            'remarks' => null,
        ]);
    }
}
