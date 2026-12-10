<?php

namespace App\Models;

use App\Enums\DeletionReason;
use Database\Factories\StoredFileFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * An uploaded file. The row is kept (soft-deleted) after the object is removed from storage.
 *
 * @property int $id
 * @property string $uuid
 * @property string $original_name
 * @property string $mime_type
 * @property string $extension
 * @property int $size_bytes
 * @property DeletionReason|null $deletion_reason
 * @property Carbon|null $deleted_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Carbon $expires_at
 */
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory, SoftDeletes;

    protected $table = 'files';

    protected $fillable = [
        /** @see StoredFile::$uuid */
        'uuid',
        /** @see StoredFile::$original_name */
        'original_name',
        /** @see StoredFile::$mime_type */
        'mime_type',
        /** @see StoredFile::$extension */
        'extension',
        /** @see StoredFile::$size_bytes */
        'size_bytes',
        /** @see StoredFile::$deletion_reason */
        'deletion_reason',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            /** @see StoredFile::$size_bytes */
            'size_bytes' => 'integer',
            /** @see StoredFile::$deletion_reason */
            'deletion_reason' => DeletionReason::class,
        ];
    }

    public function getRouteKeyName(): string
    {
        /** @see StoredFile::$uuid */
        return 'uuid';
    }

    /**
     * Not deleted and still within the retention period.
     *
     * @param  Builder<StoredFile>  $query
     */
    public function scopeActive(Builder $query): void
    {
        $query->whereNull($this->getQualifiedDeletedAtColumn())
            ->where($this->qualifyColumn(/** @see StoredFile::$created_at */ 'created_at'), '>', self::expiryCutoff());
    }

    /**
     * Past the retention period but not deleted yet.
     *
     * @param  Builder<StoredFile>  $query
     */
    public function scopeExpired(Builder $query): void
    {
        $query->whereNull($this->getQualifiedDeletedAtColumn())
            ->where($this->qualifyColumn(/** @see StoredFile::$created_at */ 'created_at'), '<=', self::expiryCutoff());
    }

    /**
     * Key of the object on the storage disk.
     */
    public function storageKey(): string
    {
        return "files/{$this->uuid}.{$this->extension}";
    }

    /**
     * @return Attribute<Carbon, never>
     */
    protected function expiresAt(): Attribute
    {
        return Attribute::get(
            fn (): Carbon => $this->created_at->copy()->addMinutes(config()->integer('files.retention_minutes'))
        );
    }

    /**
     * Files created at or before this moment are expired.
     */
    private static function expiryCutoff(): Carbon
    {
        return Carbon::now()->subMinutes(config()->integer('files.retention_minutes'));
    }
}
