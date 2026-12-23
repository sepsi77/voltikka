<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;

/**
 * The frozen data of one market review as it was imported: the three charts and the CSV.
 *
 * @property string $id
 * @property string $month YYYY-MM
 * @property string $sha256
 * @property array<string, string> $files file name => exact text
 */
class CmsReviewBundle extends Model
{
    use Immutable;

    public const UPDATED_AT = null;

    public const CSV = 'luvut.csv';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'files' => 'json:unicode',
            'actor' => 'json:unicode',
            'created_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> the data of figure 1, 2 or 3 */
    public function chart(int $number): array
    {
        return json_decode($this->files["kuva-{$number}.json"], true, flags: JSON_THROW_ON_ERROR);
    }

    public function csv(): string
    {
        return $this->files[self::CSV];
    }

    /** @return array<string, array{bytes: int, sha256: string}> */
    public function fileFacts(): array
    {
        return array_map(fn (string $text) => ['bytes' => strlen($text), 'sha256' => hash('sha256', $text)], $this->files);
    }
}
