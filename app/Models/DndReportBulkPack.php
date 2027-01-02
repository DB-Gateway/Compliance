<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DndReportBulkPack extends Model
{
    public const SCOPE_PERSONAL = 'personal';

    public const SCOPE_SHARED = 'shared';

    public const SCOPES = [
        self::SCOPE_PERSONAL,
        self::SCOPE_SHARED,
    ];

    protected $fillable = [
        'owner_user_id',
        'scope',
        'name',
        'description',
        'schema_version',
        'config_json',
    ];

    protected function casts(): array
    {
        return [
            'schema_version' => 'integer',
            'config_json' => 'array',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $q) use ($user): void {
            $q->where('scope', self::SCOPE_SHARED)
                ->orWhere(function (Builder $personal) use ($user): void {
                    $personal->where('scope', self::SCOPE_PERSONAL)
                        ->where('owner_user_id', $user->id);
                });
        });
    }
}
