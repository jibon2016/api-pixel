<?php

namespace Modules\Messenger\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Messenger\Database\Factories\ChatContactFactory;

#[Fillable(['channel', 'account_type', 'account_id', 'external_id', 'name', 'first_name', 'last_name', 'fetched_at'])]
#[UseFactory(ChatContactFactory::class)]
class ChatContact extends Model
{
    /** @use HasFactory<ChatContactFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fetched_at' => 'datetime',
        ];
    }

    public function account(): MorphTo
    {
        return $this->morphTo();
    }

    public function referrals(): HasMany
    {
        return $this->hasMany(ChatReferral::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(OrderConfirmation::class);
    }
}
