<?php

namespace Database\Factories;

use App\Models\AdminInstruction;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<AdminInstruction> */
class AdminInstructionFactory extends Factory
{
    public function definition(): array
    {
        return ['user_id' => User::factory()->state(['role' => 'admin']), 'body' => fake()->sentence(), 'departments' => ['production', 'operations', 'sales'], 'completions' => []];
    }
}
