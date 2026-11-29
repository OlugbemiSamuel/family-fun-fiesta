<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class EmailCampaignLog extends Model
{
    use HasFactory;

    protected $fillable = [
        'email',
        'name',
        'tracking_token',
        'batch_week',
        'status',
        'error_message',
        'sent_at',
        'opened_at',
    ];
}
