<?php

namespace Modules\Messenger\Enums;

enum PixelStatus: string
{
    case Pending = 'pending';
    case Sent = 'sent';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
