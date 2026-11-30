<?php

namespace App\Enums;

enum DocumentType: string
{
    case PO = 'po';
    case DELIVERY_ORDER = 'delivery_order';
    case INVOICE = 'invoice';
    case PAYMENT_REQUEST = 'payment_request';
    case PAYMENT_PROOF = 'payment_proof';
    case OTHER = 'other';
}
