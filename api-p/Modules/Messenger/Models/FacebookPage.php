<?php

namespace Modules\Messenger\Models;

use App\Models\Pixel;
use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Messenger\Database\Factories\FacebookPageFactory;

#[Fillable(['user_id', 'pixel_id', 'page_id', 'name', 'access_token'])]
#[Hidden(['access_token'])]
#[UseFactory(FacebookPageFactory::class)]
class FacebookPage extends Model
{
    /** @use HasFactory<FacebookPageFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function pixel(): BelongsTo
    {
        return $this->belongsTo(Pixel::class);
    }

    public function contacts(): MorphMany
    {
        return $this->morphMany(ChatContact::class, 'account');
    }
}
