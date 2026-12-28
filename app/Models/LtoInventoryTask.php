<?php

namespace App\Models;

use App\Services\DocumentDirectory\PrivateFileResponder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class LtoInventoryTask extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'units' => 'array',
            'version' => 'integer',
            'renewal_cycle' => 'integer',
            'exported_version' => 'integer',
            'requested_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function signedResponse(bool $preview): StreamedResponse
    {
        abort_unless($this->hasSignedFile(), 404);

        return PrivateFileResponder::stream(
            $this->signed_path,
            $this->signed_name ?: basename((string) $this->signed_path),
            'compliance-evidence/lto-inventory',
            $preview,
            fallbackDownloadMime: 'application/pdf',
        );
    }

    public function hasSignedFile(): bool
    {
        return $this->completed_at && $this->signed_path && Storage::disk('local')->fileExists($this->signed_path);
    }
}
