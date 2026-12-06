<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** A complete Indian billing address (GST state code, default 27 Maharashtra). */
    public function billedIn(string $state = '27', ?string $gstin = null): static
    {
        return $this->state(fn () => [
            'phone' => '+91 98765 43210', 'address_line1' => '12 MG Road', 'city' => 'Pune',
            'state' => $state, 'postcode' => '411001', 'country' => 'IN', 'gstin' => $gstin,
        ]);
    }

    /** A billing address outside India (export of services, billed in USD). */
    public function billedAbroad(string $country = 'US'): static
    {
        return $this->state(fn () => [
            'phone' => '+1 415 555 0100', 'address_line1' => '1 Market St', 'city' => 'San Francisco',
            'state' => 'CA', 'postcode' => '94105', 'country' => $country,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
