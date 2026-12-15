<?php

namespace App\Enums;

use App\Enums\Concerns\EnumValues;

enum InvoiceStatus: string
{
    use EnumValues;

    case UPLOADED = 'UPLOADED';
    case SCHEDULED = 'SCHEDULED';
    case ON_TRIP = 'ON_TRIP';
    case DELIVERED = 'DELIVERED';
    case PARTIAL = 'PARTIAL';
    case FAILED = 'FAILED';
    case INVOICE_RETURNED = 'INVOICE_RETURNED';
    case PAID = 'PAID';
    case CLOSED = 'CLOSED';
    case CANCELLED = 'CANCELLED';

    /** Statuses after which delivery-job changes no longer drive the invoice status. */
    public function isPostDelivery(): bool
    {
        return in_array($this, [self::INVOICE_RETURNED, self::PAID, self::CLOSED, self::CANCELLED], true);
    }
}
