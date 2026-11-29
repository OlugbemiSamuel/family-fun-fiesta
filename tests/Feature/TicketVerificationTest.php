<?php

namespace Tests\Feature;

use App\Models\Booker;
use App\Models\Booking;
use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TicketVerificationTest extends TestCase
{
    use RefreshDatabase;

    private function makeBooking(Category $category, int $quantity, string $code = '0004'): Booking
    {
        $booker = Booker::create([
            'name' => 'Test Buyer',
            'email' => 'buyer-'.uniqid().'@example.com',
            'phone' => '+2348012345678',
            'is_buyer' => true,
        ]);

        return Booking::create([
            'code' => $code,
            'confirmed' => true,
            'booker_id' => $booker->id,
            'category_id' => $category->id,
            'quantity' => $quantity,
            'status' => 'valid',
        ]);
    }

    private function makeCategory(string $name, int $admits): Category
    {
        return Category::create([
            'name' => $name,
            'amount' => 15000,
            'admits' => $admits,
            'event' => 'ff',
            'is_active' => true,
        ]);
    }

    public function test_gate_page_shows_the_recorded_quantity_not_the_category_default(): void
    {
        // Live scenario: one booking code for two Standard tickets.
        $category = $this->makeCategory('Standard', 1);
        $this->makeBooking($category, 2, '0004');

        $this->get('/t/0004')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('TicketVerify')
                ->where('booking.quantity', 2)
                ->where('booking.tickets', 2)
                ->where('booking.base_admits', 2)
                ->where('booking.bonus_adults', 0)
                ->where('booking.category.total_admits', 1)
            );
    }

    public function test_gate_page_includes_one_bonus_adult_per_group_ticket(): void
    {
        // Two Group of 3 tickets = 6 guests + 2 bonus adults = 8 admissions.
        $category = $this->makeCategory('Group of 3', 3);
        $this->makeBooking($category, 8, '0005');

        $this->get('/t/0005')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('booking.quantity', 8)
                ->where('booking.tickets', 2)
                ->where('booking.base_admits', 6)
                ->where('booking.bonus_adults', 2)
                ->where('booking.category.total_admits', 4)
            );
    }

    public function test_four_group_of_five_tickets_admit_twenty_four_people(): void
    {
        // 4 × Group of 5 = 20 guests + 4 bonus adults = 24 admissions.
        $category = $this->makeCategory('Group of 5', 5);
        $this->makeBooking($category, 24, '0006');

        $this->get('/t/0006')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('booking.quantity', 24)
                ->where('booking.tickets', 4)
                ->where('booking.base_admits', 20)
                ->where('booking.bonus_adults', 4)
                ->where('booking.category.total_admits', 6)
            );
    }

    public function test_admin_check_in_redirects_back_to_the_gate_page(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $category = $this->makeCategory('Standard', 1);
        $booking = $this->makeBooking($category, 2, '0004');

        $this->actingAs($admin)
            ->post(route('dashboard.check-in', '0004'))
            ->assertRedirect('/t/0004')
            ->assertSessionHas('status');

        $booking->refresh();
        $this->assertNotNull($booking->checked_in_at);
        $this->assertSame($admin->id, (int) $booking->checked_in_by);
    }

    public function test_check_in_returns_an_inertia_friendly_error_for_an_unknown_code(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'email_verified_at' => now(),
        ]);

        $this->actingAs($admin)
            ->from('/t/9999')
            ->post('/dashboard/check-in/9999')
            ->assertRedirect('/t/9999')
            ->assertSessionHasErrors('check_in');
    }

    public function test_check_in_is_limited_to_the_configured_admin(): void
    {
        config()->set('services.admin.email', 'admin@example.com');

        $user = User::factory()->create([
            'email' => 'staff@example.com',
            'email_verified_at' => now(),
        ]);

        $category = $this->makeCategory('Standard', 1);
        $this->makeBooking($category, 1, '0007');

        $this->actingAs($user)
            ->post('/dashboard/check-in/0007')
            ->assertForbidden();
    }
}
