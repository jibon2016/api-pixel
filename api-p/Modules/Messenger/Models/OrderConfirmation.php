<?php

namespace Modules\Messenger\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Messenger\Database\Factories\OrderConfirmationFactory;
use Modules\Messenger\Enums\PixelStatus;

#[Fillable(['chat_contact_id', 'chat_referral_id', 'channel', 'message_id', 'message_text', 'ad_id', 'confirmed_at', 'pixel_status', 'pixel_sent_at', 'pixel_fbtrace_id', 'pixel_error'])]
#[UseFactory(OrderConfirmationFactory::class)]
class OrderConfirmation extends Model
{
    /** @use HasFactory<OrderConfirmationFactory> */
    use HasFactory;

    protected $attributes = [
        'pixel_status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'confirmed_at' => 'datetime',
            'pixel_status' => PixelStatus::class,
            'pixel_sent_at' => 'datetime',
        ];
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(ChatContact::class, 'chat_contact_id');
    }

    public function referral(): BelongsTo
    {
        return $this->belongsTo(ChatReferral::class, 'chat_referral_id');
    }
}
