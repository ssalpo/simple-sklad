<?php

namespace Database\Factories;

use App\Models\Client;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Order>
 */
class OrderFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return ['number' => 'Z-'.fake()->unique()->numerify('########-###'), 'client_id' => Client::factory(), 'created_by' => User::factory(), 'status' => 'completed', 'currency' => 'TJS', 'total_amount' => 1000, 'paid_amount' => 1000, 'debt_amount' => 0];
    }
}
