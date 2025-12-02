<?php

namespace Database\Seeders;

use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        Product::create([
            'name' => 'Flash Sale Product',
            'sku' => 'FLASH-001',
            'price' => 99.99,
            'total_stock' => 100,
            'available_stock' => 100,
            'is_active' => true,
        ]);

        $this->command->info('Flash sale product created with 100 units in stock');
    }
}
