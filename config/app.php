<?php

declare(strict_types=1);

return [
    /*
     |--------------------------------------------------------------
     | Security configuration
     |--------------------------------------------------------------
     */
    'pepper' => getenv('BEBRAS_VERIFICATION_PEPPER') ?: 'change-this-pepper-now',
    'rate_limit' => [
        'max_attempts' => 5,
        'lockout_seconds' => 300,
    ],
    'download_token_ttl' => 120,
];

