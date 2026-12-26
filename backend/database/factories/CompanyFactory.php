<?php

namespace Database\Factories;

use App\Models\Company;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Company> */
class CompanyFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'COM-'.fake()->unique()->numerify('######'),
            'legal_name' => fake()->company(), 'organization_type' => 'LLC',
            'incorporation_country' => 'US', 'country' => 'US', 'region' => 'GA',
            'city' => 'Dacula', 'address_line1' => '100 Example Lane', 'postal_code' => '30019',
            'phone' => '+16785550101', 'email' => fake()->safeEmail(),
            'contact_first_name' => fake()->firstName(), 'contact_last_name' => fake()->lastName(),
            'contact_phone' => '+16785550102', 'contact_email' => fake()->safeEmail(),
            'status' => 'PENDING', 'version' => 1,
            'created_by' => User::factory(),
            'updated_by' => fn (array $attributes) => $attributes['created_by'],
        ];
    }
}
