<?php

namespace App\Models\Cms;

use Illuminate\Database\Eloquent\Model;

/**
 * One file of an asset. Its name is its width in pixels (WebP), or "social" (JPEG, because the
 * layout declares every og:image as JPEG).
 *
 * @property string $asset_id
 * @property string $name
 * @property int $width
 * @property int $height
 * @property int $bytes
 * @property string $sha256
 * @property string|null $file path under public/, only for a bundled asset
 */
class CmsAssetVariant extends Model
{
    use Immutable;

    public const SOCIAL = 'social';

    public $timestamps = false;

    protected $guarded = [];

    protected $hidden = ['data'];

    protected function casts(): array
    {
        return ['width' => 'integer', 'height' => 'integer', 'bytes' => 'integer'];
    }

    public function mime(): string
    {
        return $this->name === self::SOCIAL ? 'image/jpeg' : 'image/webp';
    }

    public function fileName(): string
    {
        return $this->name.($this->name === self::SOCIAL ? '.jpg' : '.webp');
    }

    /**
     * The public address, relative to the site. An uploaded asset answers 404 there until a
     * published revision refers to it; a preview uses AssetRepository::dataUri().
     */
    public function url(): string
    {
        return $this->file === null ? "/media/{$this->asset_id}/{$this->fileName()}" : '/'.$this->file;
    }
}
