<?php

return [
    'dsn' => env('LOGTAKES_DSN'),
    'release' => env('LOGTAKES_RELEASE'),
    // Only fixed application messages belong here. Other exception messages may contain user data.
    'public_messages' => [],
    'queue' => env('LOGTAKES_QUEUE_CONNECTION'),
];
