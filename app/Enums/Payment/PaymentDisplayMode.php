<?php

namespace App\Enums\Payment;

enum PaymentDisplayMode: string
{
    case Popup = 'popup';
    case Redirect = 'redirect';
    case Simulated = 'simulated';
}
