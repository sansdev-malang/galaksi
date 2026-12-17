<?php

namespace App\Enums;

enum TicketStatus: string
{
    case PENDING_PAYMENT = 'pending_payment';
    case ACTIVE = 'active';
    case CHECKED_IN = 'checked_in';
    case CANCELLED = 'cancelled';
}
