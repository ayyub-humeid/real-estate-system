<?php

return [
    // Days a company keeps working after its subscription ends, with a warning, before access stops.
    'grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 14),

    // Days before the end date when the company's admins are reminded.
    'reminder_days' => [30, 7, 1],
];
