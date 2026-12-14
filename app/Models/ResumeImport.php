<?php

namespace App\Models;

use App\Enums\ResumeImportSource;
use App\Enums\ResumeImportStatus;
use Carbon\CarbonImmutable;
use Database\Factories\ResumeImportFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

/**
 * Un import de CV (arhivă LinkedIn sau PDF). Draftul expiră după 24h și e șters de `model:prune`.
 *
 * @property int $id
 * @property int $user_id
 * @property int|null $resume_id
 * @property ResumeImportSource $source
 * @property ResumeImportStatus $status
 * @property string|null $file_path
 * @property string|null $original_name
 * @property bool $use_ai
 * @property string|null $extractor
 * @property string|null $detected_locale
 * @property string|null $extracted_text
 * @property array<string, mixed>|null $draft
 * @property list<string>|null $warnings
 * @property string|null $error
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read User $user
 * @property-read Resume|null $resume
 */
class ResumeImport extends Model
{
    /** @use HasFactory<ResumeImportFactory> */
    use HasFactory, Prunable;

    public const DISK = 'local';

    /**
     * Toate câmpurile sunt setate din cod (procesor, componente), nu din formular.
     *
     * @var list<string>
     */
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'source' => ResumeImportSource::class,
            'status' => ResumeImportStatus::class,
            'use_ai' => 'boolean',
            'extracted_text' => 'encrypted',
            'draft' => 'encrypted:array',
            'warnings' => 'array',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Resume, $this>
     */
    public function resume(): BelongsTo
    {
        return $this->belongsTo(Resume::class);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    public function deleteFile(): void
    {
        if ($this->file_path) {
            Storage::disk(self::DISK)->delete($this->file_path);
            $this->file_path = null;
        }
    }

    /**
     * Importurile expirate (draft mai vechi de 24h) se șterg cu tot cu fișier.
     *
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return $this->newQuery()->where('expires_at', '<=', now());
    }

    protected function pruning(): void
    {
        $this->deleteFile();
    }

    protected static function booted(): void
    {
        static::deleting(function (ResumeImport $import): void {
            $import->deleteFile();
        });
    }
}
