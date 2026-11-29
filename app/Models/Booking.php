<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Booking extends Model
{
    use HasFactory;

    protected $fillable = [
        'order_id', 'ticket_number', 'group_label',
        'category_id', 'code',
        'payment_id', 'booker_id', 'confirmed',
        'quantity', 'status',
        'attendee_name', 'attendee_email', 'notified_at',
        'checked_in_at', 'checked_in_by', 'qr_path',
    ];

    protected $casts = [
        'confirmed' => 'boolean',
        'ticket_number' => 'integer',
        'checked_in_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    /**
     * Get the booker that owns the Booking
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function booker()
    {
        return $this->belongsTo(Booker::class);
    }

    /**
     * Get the category that owns the Booking
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function category()
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * Get the payment that owns the Booking
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }

    /**
     * Human-readable ticket label for the gate/accreditation modal:
     * "Ticket 3 of Group 2" or "Ticket 1 of Standard".
     */
    public function ticketLabel(): string
    {
        $number = (int) ($this->ticket_number ?: 1);
        $label = $this->group_label ?? ($this->category?->name ?? 'Standard');

        return "Ticket {$number} of {$label}";
    }

    /**
     * Display name: attendee name if provided, otherwise booker name.
     */
    public function displayName(): string
    {
        return $this->attendee_name ?? $this->booker?->name ?? 'Unknown';
    }

    /**
     * Display email: attendee email if provided, otherwise booker email.
     */
    public function displayEmail(): string
    {
        return $this->attendee_email ?? $this->booker?->email ?? 'No email on record';
    }

    /**
     * Whether this ticket has been checked in at the gate.
     */
    public function isCheckedIn(): bool
    {
        return (bool) $this->checked_in_at;
    }

    /**
     * Whether this ticket's QR email has been sent at least once.
     */
    public function isNotified(): bool
    {
        return (bool) $this->notified_at;
    }
}
