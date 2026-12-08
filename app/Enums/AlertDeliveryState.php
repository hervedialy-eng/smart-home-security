<?php

namespace App\Enums;

enum AlertDeliveryState: string
{
    case Pending = 'pending';
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Acknowledged = 'acknowledged';
}
