<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PermitReminderDispatch extends Model
{
    public const WINDOW_TWO_MONTHS = '2_months';

    public const WINDOW_SIX_MONTHS = '6_months';

    public const WINDOW_TWO_MONTHS_FOLLOWUP = '2_months_followup';

    protected $fillable = [
        'remindable_type',
        'remindable_id',
        'reminder_window',
        'expiry_date',
        'dispatched_at',
    ];

    protected function casts(): array
    {
        return [
            'expiry_date' => 'date',
            'dispatched_at' => 'datetime',
        ];
    }
}
