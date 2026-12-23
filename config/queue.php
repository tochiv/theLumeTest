<?php

return [

    'default' => env('QUEUE_CONNECTION', 'redis'),

    'connections' => [

        'sync' => [
            'driver' => 'sync',
        ],

        // retry_after больше таймаута задачи (45 с), иначе Redis отдаст её второму воркеру,
        // пока первый ещё работает.
        'redis' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => 'default',
            'retry_after' => 90,
            'block_for' => null,
            'after_commit' => true,
        ],

        // Долгие задачи, например импорт файла. Таймаут воркера 600 с.
        'redis-long' => [
            'driver' => 'redis',
            'connection' => 'default',
            'queue' => 'background',
            'retry_after' => 660,
            'block_for' => null,
            'after_commit' => true,
        ],

    ],

    'failed' => [
        'driver' => 'database-uuids',
        'database' => env('DB_CONNECTION', 'pgsql'),
        'table' => 'failed_jobs',
    ],

];
