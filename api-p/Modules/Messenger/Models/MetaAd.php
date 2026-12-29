<?php

namespace Modules\Messenger\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Modules\Messenger\Database\Factories\MetaAdFactory;

#[Fillable(['ad_id', 'name', 'adset_name', 'campaign_name', 'fetched_at'])]
#[UseFactory(MetaAdFactory::class)]
class MetaAd extends Model
{
    /** @use HasFactory<MetaAdFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'fetched_at' => 'datetime',
        ];
    }
}
