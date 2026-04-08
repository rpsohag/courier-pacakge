<?php

namespace Zatiq\Courier\Tests\Factories;

use Faker\Factory;
use Faker\Generator;

/**
 * Delivery Request Factory
 *
 * Generates realistic test data for delivery requests.
 */
class DeliveryRequestFactory
{
    protected Generator $faker;

    public function __construct(?Generator $faker = null)
    {
        $this->faker = $faker ?? Factory::create();
    }

    /**
     * Create a delivery request with realistic data.
     */
    public function create(array $overrides = []): array
    {
        return array_merge([
            'recipient_name' => $this->faker->name(),
            'recipient_phone' => $this->generateBangladeshiPhone(),
            'recipient_address' => $this->generateBangladeshiAddress(),
            'amount_to_collect' => $this->faker->numberBetween(50, 5000),
            'item_description' => $this->faker->sentence(3),
            'item_weight' => $this->faker->randomFloat(1, 0.1, 10),
            'item_quantity' => $this->faker->numberBetween(1, 10),
        ], $overrides);
    }

    /**
     * Create a bulk delivery request.
     */
    public function createBulk(int $count = 10): array
    {
        $deliveries = [];

        for ($i = 0; $i < $count; $i++) {
            $deliveries[] = $this->create();
        }

        return $deliveries;
    }

    /**
     * Create a delivery request for specific courier.
     */
    public function createForCourier(string $courier): array
    {
        $baseData = $this->create();

        return match ($courier) {
            'steadfast' => array_merge($baseData, [
                'pickup_point' => $this->faker->word(),
            ]),
            'pathao' => array_merge($baseData, [
                'item_type' => $this->faker->randomElement(['document', 'parcel']),
            ]),
            'redx' => array_merge($baseData, [
                'parcel_type' => $this->faker->randomElement(['normal', 'fragile']),
            ]),
            default => $baseData,
        };
    }

    /**
     * Create a delivery request with invalid data for testing.
     */
    public function createInvalid(): array
    {
        return [
            'recipient_name' => '', // Empty
            'recipient_phone' => '123', // Invalid phone
            'recipient_address' => '', // Empty
            'amount_to_collect' => -100, // Negative amount
        ];
    }

    /**
     * Generate a realistic Bangladeshi phone number.
     */
    protected function generateBangladeshiPhone(): string
    {
        $prefixes = ['017', '018', '016', '015', '019', '013'];
        $prefix = $this->faker->randomElement($prefixes);

        return $prefix.$this->faker->numerify('#######');
    }

    /**
     * Generate a realistic Bangladeshi address.
     */
    protected function generateBangladeshiAddress(): string
    {
        $areas = ['Dhanmondi', 'Gulshan', 'Banani', 'Mirpur', 'Uttara', 'Mohammadpur', 'Wari'];
        $cities = ['Dhaka', 'Chittagong', 'Sylhet', 'Rajshahi'];

        return sprintf(
            '%s, %s, %s-%s',
            $this->faker->streetAddress(),
            $this->faker->randomElement($areas),
            $this->faker->randomElement($cities),
            $this->faker->postcode()
        );
    }
}
