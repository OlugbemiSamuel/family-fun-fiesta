<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    use HasFactory;

    protected $fillable = [
        'amount', 'booker_id', 'tx_ref', 'tx_id',
    ];

    protected $casts = [
        'amount' => 'float',
        'amount_minor' => 'integer',
        'expected_amount_minor' => 'integer',
        'paid_at' => 'datetime',
        'notified_at' => 'datetime',
    ];

    public function booker()
    {
        return $this->belongsTo(Booker::class);
    }

    public function bookings()
    {
        return $this->hasMany(Booking::class);
    }
}
