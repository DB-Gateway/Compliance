<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Department extends Model
{
    use HasFactory;

    public const DEFAULT_DEPARTMENTS = [
        'Dealers Network Development',
        'Vehicle Sales Department',
        'Treasury Department',
        'Stockyard Management',
        'Service Division',
        'Security Department',
        'Sales Operations Department',
        'Purchasing',
        'Property Management Department',
        'Permits And Licenses',
        'Parts Department',
        'Marketing Division',
        'Markane Manufacturing',
        'LTO And Registration Department',
        'Inventory Division',
        'Insurance Department',
        'Information Technology Department',
        'Human Resources Division',
        'Financial Reporting And Bir Compliance Department',
        'Executive Office',
        'Customer Experience Division',
        'Credit And Collection Department',
        'Business Process Management Department',
        'Business Development Division',
        'Area Operation Department',
        'Aftersales Division',
        'Accounts Receivable Department',
        'Accounts Payable Department',
    ];

    protected $fillable = [
        'code',
        'name',
        'description',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public static function getAvailableNames(): array
    {
        $dbDepts = static::where('is_active', true)->orderBy('name')->pluck('name')->all();

        return ! empty($dbDepts) ? $dbDepts : self::DEFAULT_DEPARTMENTS;
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'department', 'name');
    }
}
