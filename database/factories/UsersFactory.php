<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Modules\Core\Models\Users;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Modules\Core\Models\Users>
 */
class UsersFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\Illuminate\Database\Eloquent\Model>
     */
    protected $model = Users::class;

    protected static ?string $defaultPassword = null;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id'         => 1,
            'site_id'           => 1,
            'firstName'         => $this->faker->firstName(),
            'lastName'          => $this->faker->lastName(),
            'email'             => $this->faker->unique()->safeEmail(),
            'password'          => static::$defaultPassword ??= Hash::make('password123'),
            'email_verified_at' => now(),
        ];
    }

    public function forTenantAndSite(int $tenantId, ?int $siteId = null): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenantId,
            'site_id'   => $siteId,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn (): array => [
            'email_verified_at' => null,
        ]);
    }
}
