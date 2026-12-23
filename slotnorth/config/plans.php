<?php

declare(strict_types=1);

// Prices before tax, in cents. Section 5, F17.
// stripe_price_id comes from your Stripe account and is needed from Phase 8, outside demo mode.

return [
    'trial' => ['days' => 30, 'practitioners' => 5, 'sms_segments' => 100],
    'grace_days' => 14,
    'plans' => [
        'solo' => ['price_cents' => 2900, 'practitioners' => 1, 'sms_segments' => 100, 'stripe_price_id' => null],
        'clinic' => ['price_cents' => 3900, 'practitioners' => 5, 'sms_segments' => 300, 'stripe_price_id' => null],
    ],
];
