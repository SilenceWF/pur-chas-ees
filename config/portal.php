<?php

return [
    // Email + password login. Meant for first setup and testing; production normally uses Microsoft SSO.
    'local_auth' => (bool) env('ENABLE_LOCAL_AUTH', false),

    // Quotes, invoices and receipts (PDF or photo): maximum size in kilobytes.
    'attachments' => [
        'max_kb' => (int) env('ATTACHMENT_MAX_KB', 10240),
    ],
];
