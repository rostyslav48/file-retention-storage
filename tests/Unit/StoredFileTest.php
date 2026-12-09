<?php

namespace Tests\Unit;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoredFileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['files.retention_minutes' => 1440]);
        $this->freezeSecond();
    }

    public function test_expires_at_is_created_at_plus_retention(): void
    {
        $file = StoredFile::factory()->create();

        $this->assertTrue($file->expires_at->equalTo($file->created_at->copy()->addMinutes(1440)));
        // The accessor must not modify created_at.
        $this->assertTrue($file->created_at->equalTo(now()));
    }

    public function test_expires_at_follows_the_configured_retention(): void
    {
        config(['files.retention_minutes' => 2]);

        $file = StoredFile::factory()->create();

        $this->assertTrue($file->expires_at->equalTo(now()->addMinutes(2)));
    }

    public function test_file_is_active_until_the_retention_period_passes(): void
    {
        $file = StoredFile::factory()->create();

        $this->travel(1440 * 60 - 1)->seconds();

        $this->assertSame([$file->id], StoredFile::active()->pluck('id')->all());
        $this->assertSame([], StoredFile::expired()->pluck('id')->all());
    }

    public function test_file_is_expired_once_the_retention_period_passes(): void
    {
        $file = StoredFile::factory()->create();

        $this->travel(1440)->minutes();

        $this->assertSame([], StoredFile::active()->pluck('id')->all());
        $this->assertSame([$file->id], StoredFile::expired()->pluck('id')->all());
    }

    public function test_scopes_separate_new_and_old_files(): void
    {
        $old = StoredFile::factory()->create();
        $this->travel(25)->hours();
        $new = StoredFile::factory()->create();

        $this->assertSame([$new->id], StoredFile::active()->pluck('id')->all());
        $this->assertSame([$old->id], StoredFile::expired()->pluck('id')->all());
    }

    public function test_deleted_files_are_neither_active_nor_expired(): void
    {
        StoredFile::factory()->deleted()->create();
        StoredFile::factory()->expired()->deleted(DeletionReason::Expired)->create();

        $this->assertSame(0, StoredFile::active()->count());
        $this->assertSame(0, StoredFile::expired()->count());
        // The scopes still exclude them when trashed rows are requested.
        $this->assertSame(0, StoredFile::withTrashed()->active()->count());
        $this->assertSame(0, StoredFile::withTrashed()->expired()->count());
        $this->assertSame(2, StoredFile::withTrashed()->count());
    }

    public function test_storage_key_is_built_from_uuid_and_extension(): void
    {
        $file = StoredFile::factory()->docx()->create();

        $this->assertSame("files/{$file->uuid}.docx", $file->storageKey());
    }

    public function test_uuid_is_the_route_key_and_deletion_reason_is_cast(): void
    {
        $file = StoredFile::factory()->deleted(DeletionReason::Expired)->create();

        $this->assertSame($file->uuid, $file->getRouteKey());
        $this->assertSame(DeletionReason::Expired, StoredFile::withTrashed()->findOrFail($file->id)->deletion_reason);
    }
}
