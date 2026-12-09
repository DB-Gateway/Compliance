<?php

namespace App\Models;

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
        $disk = Storage::disk('local');
        abort_unless($this->completed_at && $this->signed_path && $disk->fileExists($this->signed_path), 404);

        return $disk->response($this->signed_path, $this->signed_name, [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $preview ? 'inline' : 'attachment');
    }
}
