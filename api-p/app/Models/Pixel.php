<?php

namespace App\Models;

use Database\Factories\PixelFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['name', 'platform', 'pixel_id', 'capi_access_token', 'is_active'])]
#[Hidden(['capi_access_token'])]
class Pixel extends Model
{
    /** @use HasFactory<PixelFactory> */
    use HasFactory;

    protected $attributes = [
        'platform' => 'custom',
        'is_active' => true,
    ];

    protected function casts(): array
    {
        return [
            'capi_access_token' => 'encrypted',
            'is_active' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
