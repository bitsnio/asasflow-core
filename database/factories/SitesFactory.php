<?php

declare(strict_types=1);

namespace Modules\Core\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Core\Models\Sites;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Modules\Core\Models\Sites>
 */
class SitesFactory extends Factory
{
    /**
     * The name of the factory's corresponding model.
     *
     * @var class-string<\Illuminate\Database\Eloquent\Model>
     */
    protected $model = Sites::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $city = $this->faker->city();

        return [
            'tenant_id' => 1,
            'name'      => "{$city} Branch",
            'code'      => strtoupper($this->faker->unique()->bothify('SITE-####')),
            'phone'     => $this->faker->numerify('+1-###-###-####'),
            'email'     => $this->faker->unique()->companyEmail(),
            'address'   => $this->faker->streetAddress() . ', ' . $city,
            'is_active' => true,
        ];
    }

    public function forTenant(int $tenantId): static
    {
        return $this->state(fn (): array => [
            'tenant_id' => $tenantId,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => [
            'is_active' => false,
        ]);
    }
}
