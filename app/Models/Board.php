<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Board extends Model
{
    public const PUBLIC_FONT_SIZES = [
        'title' => [18, 20, 24, 28, 32, 36, 40, 44, 48],
        'description' => [12, 14, 16, 18, 20, 22, 24, 28, 32],
    ];

    public const PUBLIC_FONT_SCREENS = [
        'mobile' => ['min' => 0, 'label' => 'До 650 px', 'suffix' => '_mobile'],
        'tablet' => ['min' => 651, 'label' => '651–999 px', 'suffix' => '_tablet'],
        'desktop' => ['min' => 1000, 'label' => 'От 1000 px', 'suffix' => ''],
    ];

    public static function publicFontColumn(string $screen, string $field): string
    {
        return "public_{$field}_size".self::PUBLIC_FONT_SCREENS[$screen]['suffix'];
    }

    protected $fillable = [
        'name',
        'pin_code',
    ];

    protected $hidden = ['api_key', 'api_key_hash'];

    protected $casts = ['api_key' => 'encrypted'];

    protected static function booted(): void
    {
        static::creating(function (self $board): void {
            $board->generateApiKey();
        });
    }

    public function resetApiKey(): void
    {
        $this->generateApiKey();
        $this->save();
    }

    private function generateApiKey(): void
    {
        $key = 'lvl_'.Str::random(64);
        $this->api_key = $key;
        $this->api_key_hash = hash('sha256', $key);
    }

    public function goals(): HasMany
    {
        return $this->hasMany(Goal::class);
    }
}
