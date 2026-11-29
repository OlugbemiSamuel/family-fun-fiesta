<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Category extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'amount', 'image', 'description', 'admits', 'capacity',
        'is_active', 'event', 'slug', 'sort_order',
    ];

    /**
     * Get all of the bookings for the Category
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }

    /**
     * Group tiers include one bonus adult per ticket.
     */
    public function isGroup(): bool
    {
        $name = strtolower((string) $this->name);
        $slug = strtolower((string) ($this->slug ?? ''));

        return str_contains($name, 'group of 3')
            || str_contains($name, 'group of 5')
            || str_contains($slug, 'group-of-3')
            || str_contains($slug, 'group-of-5');
    }

    /**
     * Admissions covered by one ticket of this tier, including the bonus adult
     * that group tickets include.
     */
    public function admitsPerTicket(): int
    {
        return max(1, (int) ($this->admits ?? 1)) + ($this->isGroup() ? 1 : 0);
    }
}
