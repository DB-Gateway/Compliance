<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Branch extends Model
{
    use HasFactory;

    protected $fillable = [
        'area_id',
        'code',
        'name',
        'brand',
        'address',
        'branch_head_name',
        'branch_head_role',
        'branch_head_mobile',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    public function brands(): BelongsToMany
    {
        return $this->belongsToMany(Brand::class, 'branch_brand')
            ->withTimestamps();
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'branch_id');
    }

    public function primaryUsers(): HasMany
    {
        return $this->hasMany(User::class, 'branch_id');
    }

    public function assignedUsers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'user_branch_assignments')
            ->withTimestamps();
    }

    public function managedSiblingBranches(): Collection
    {
        if (! $this->branch_head_name) {
            return static::whereKey($this->id)->get();
        }

        return static::where('branch_head_name', $this->branch_head_name)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    public function managedBranchIds(): array
    {
        return $this->managedSiblingBranches()->pluck('id')->all();
    }
}
