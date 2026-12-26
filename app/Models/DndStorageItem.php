<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

final class DndStorageItem extends Model
{
    protected $fillable = ['department', 'scope', 'parent_id', 'kind', 'title', 'name_key', 'path', 'filename', 'mime', 'created_by'];

    protected $attributes = [
        'department' => 'dnd',
    ];

    protected static function booted(): void
    {
        self::addGlobalScope('department_dnd', function (Builder $builder): void {
            $builder->where($builder->getModel()->getTable().'.department', 'dnd');
        });
    }

    public const TYPES = [
        'folder' => ['Folder', 'folder'],
        'upload' => ['File', 'upload'],
    ];

    public static function location(?Company $company, ?DealerApplication $dealer, ?DndDocumentFolder $legacy, ?string $year = null): string
    {
        if ($dealer) {
            abort_unless($company && $dealer->site?->company_id === $company->id, 404);

            return 'dealer:'.$dealer->id.($year ? ':year:'.$year : '');
        }

        return $company ? 'company:'.$company->id : ($legacy ? 'legacy:'.$legacy->id : 'root');
    }

    public static function folder(string $scope, int $id): self
    {
        return self::where('scope', $scope)->where('kind', 'folder')->findOrFail($id);
    }

    public function properties(): array
    {
        $disk = Storage::disk('local');
        $size = $this->path && $disk->fileExists($this->path) ? $disk->size($this->path) : null;
        $zone = config('compliance.sla.timezone', 'Asia/Manila');

        return [
            'id' => $this->id,
            'title' => $this->title,
            'filename' => $this->filename,
            'type' => $this->kind === 'folder' ? 'Folder' : ($this->mime ?: 'File'),
            'size' => $size === null ? null : number_format($size).' bytes',
            'created' => $this->created_at?->timezone($zone)->format('M j, Y, g:i A'),
            'modified' => $this->updated_at?->timezone($zone)->format('M j, Y, g:i A'),
            'url' => route('dnd.storage.rename', $this),
            'replaceUrl' => $this->path ? route('dnd.storage.replace', $this) : null,
            'revision' => $this->path ? hash('sha256', $this->path) : null,
        ];
    }

    public function directoryFile(): array
    {
        $properties = $this->properties();

        return [
            'storage' => $properties,
            'id' => 'storage-'.$this->id,
            'title' => $this->title,
            'file_name' => $this->filename,
            'mime_type' => $this->mime,
            'available' => $properties['size'] !== null,
            'preview_url' => route('dnd.storage.file', $this),
            'download_url' => route('dnd.storage.file', [$this, 'download' => 1]),
        ];
    }
}
