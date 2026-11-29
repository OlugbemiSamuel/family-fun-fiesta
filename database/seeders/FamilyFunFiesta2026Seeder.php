<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

/**
 * Restores the Family Fun Fiesta 2026 ticket catalog.
 *
 * Safe to run repeatedly: rows are matched by id and updated in place.
 */
class FamilyFunFiesta2026Seeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'id' => 1,
                'name' => 'Standard',
                'amount' => 15000,
                'image' => 'images/2026/tickets/standard.jpg',
                'description' => 'One full day of wonder — every ride, game and attraction.',
                'admits' => 1,
                'capacity' => 2000,
                'is_active' => true,
                'event' => 'ff',
                'slug' => 'standard',
                'sort_order' => 1,
            ],
            [
                'id' => 2,
                'name' => 'Group of 3',
                'amount' => 40000,
                'image' => 'images/2026/tickets/group-of-3.jpg',
                'description' => 'Bring the crew. Three admissions on one ticket.',
                'admits' => 3,
                'capacity' => 800,
                'is_active' => true,
                'event' => 'ff',
                'slug' => 'group-of-3',
                'sort_order' => 2,
            ],
            [
                'id' => 3,
                'name' => 'Group of 5',
                'amount' => 70000,
                'image' => 'images/2026/tickets/group-of-5.jpg',
                'description' => 'The whole family, one QR code, the best value of the day.',
                'admits' => 5,
                'capacity' => 400,
                'is_active' => true,
                'event' => 'ff',
                'slug' => 'group-of-5',
                'sort_order' => 3,
            ],
        ];

        foreach ($categories as $category) {
            Category::updateOrCreate(['id' => $category['id']], $category);
        }
    }
}
