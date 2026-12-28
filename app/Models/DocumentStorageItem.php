<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

final class DocumentStorageItem extends Model
{
    protected $table = 'dnd_storage_items';

    public const DEPARTMENT_DND = 'dnd';

    public const DEPARTMENT_PERMITS = 'permits_licenses';

    public const DEPARTMENT_SALES_SUPPORT = 'sales_support';

    public const TYPES = [
        'folder' => ['Folder', 'folder'],
        'upload' => ['File', 'upload'],
    ];

    protected $fillable = [
        'department',
        'scope',
        'parent_id',
        'kind',
        'title',
        'name_key',
        'path',
        'filename',
        'mime',
        'created_by',
    ];

    public function scopeForDepartment(Builder $query, string $department): Builder
    {
        return $query->where('department', $department);
    }

    public static function siteLocation(Site $site, ?string $year = null): string
    {
        return 'site:'.$site->id.($year ? ':year:'.$year : '');
    }

    public static function sitePhotosLocation(Site $site): string
    {
        return 'site:'.$site->id.':photos';
    }

    public static function folder(string $department, string $scope, int $id): self
    {
        return self::where('department', $department)
            ->where('scope', $scope)
            ->where('kind', 'folder')
            ->findOrFail($id);
    }

    public function properties(string $renameUrl, ?string $replaceUrl = null): array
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
            'url' => $renameUrl,
            'replaceUrl' => $this->path ? $replaceUrl : null,
            'revision' => $this->path ? hash('sha256', $this->path) : null,
        ];
    }

    public function directoryFile(string $renameUrl, ?string $replaceUrl, string $previewUrl, string $downloadUrl): array
    {
        $properties = $this->properties($renameUrl, $replaceUrl);

        return [
            'storage' => $properties,
            'id' => 'storage-'.$this->id,
            'title' => $this->title,
            'file_name' => $this->filename,
            'mime_type' => $this->mime,
            'available' => $properties['size'] !== null,
            'preview_url' => $previewUrl,
            'download_url' => $downloadUrl,
        ];
    }
}
