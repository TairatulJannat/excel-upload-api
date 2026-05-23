<?php

return [
    'transactions' => [
        // Use DB transactions for imports; null handler causes
        // "Unable to resolve NULL driver" in TransactionManager.
        'handler' => 'db',
        'db' => [
            'connection' => env('DB_CONNECTION', 'oracle'),
        ],
    ],
];
