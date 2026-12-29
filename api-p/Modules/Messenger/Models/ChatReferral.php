<?php

namespace Modules\Messenger\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Messenger\Database\Factories\ChatReferralFactory;

#[Fillable(['chat_contact_id', 'ad_id', 'ad_title', 'source', 'ref', 'received_at'])]
#[UseFactory(ChatReferralFactory::class)]
class ChatReferral extends Model
{
    /** @use HasFactory<ChatReferralFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'received_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ChatContact::class, 'chat_contact_id');
    }
}
