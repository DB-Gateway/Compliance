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
    protected static ?string $password;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'username' => fake()->unique()->regexify('dnd[a-z]{10}'),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'system_role' => User::ROLE_DND,
            'department' => 'Dealers Network Development',
            'account_status' => User::STATUS_ACTIVE,
            'must_change_password' => false,
            'password_changed_at' => now(),
        ];
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'system_role' => User::ROLE_SYSTEM_ADMIN,
            'department' => 'Information Technology Department',
        ]);
    }

    public function dnd(): static
    {
        return $this->state(fn (array $attributes) => [
            'system_role' => User::ROLE_DND,
            'department' => 'Dealers Network Development',
        ]);
    }

    public function permitsLicenses(): static
    {
        return $this->state(fn (array $attributes) => [
            'system_role' => User::ROLE_PERMITS_LICENSES,
            'department' => 'Permits And Licenses',
        ]);
    }

    public function bir(): static
    {
        return $this->state(fn (array $attributes) => [
            'system_role' => User::ROLE_BIR,
            'department' => User::defaultDepartmentForRole(User::ROLE_BIR),
        ]);
    }

    public function inventory(): static
    {
        return $this->state(fn (array $attributes) => [
            'system_role' => User::ROLE_INVENTORY,
            'department' => User::defaultDepartmentForRole(User::ROLE_INVENTORY),
        ]);
    }

    public function mustChangePassword(): static
    {
        return $this->state(fn (array $attributes) => [
            'must_change_password' => true,
            'password_changed_at' => null,
            'temporary_password_generated_at' => now(),
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_status' => User::STATUS_INACTIVE,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'account_status' => User::STATUS_SUSPENDED,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
