<?php

namespace Database\Factories;

use App\Enums\DeletionReason;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Creates database rows only; tests that need the object must put it on the disk at storageKey().
 *
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    protected $model = StoredFile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'original_name' => fake()->word().'.pdf',
            'mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'size_bytes' => fake()->numberBetween(1_000, 5_000_000),
        ];
    }

    public function docx(): static
    {
        return $this->state(fn (): array => [
            'original_name' => fake()->word().'.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'extension' => 'docx',
        ]);
    }

    /**
     * Uploaded long enough ago to be past retention, but not yet deleted.
     */
    public function expired(): static
    {
        return $this->state(fn (): array => [
            'created_at' => Carbon::now()->subMinutes(config()->integer('files.retention_minutes') + 1),
        ]);
    }

    public function deleted(DeletionReason $reason = DeletionReason::Manual): static
    {
        return $this->state(fn (): array => [
            'deleted_at' => Carbon::now(),
            'deletion_reason' => $reason,
        ]);
    }
}
