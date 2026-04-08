<?php

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\ServerException;

return [
    /*
    |--------------------------------------------------------------------------
    | Default Courier Driver
    |--------------------------------------------------------------------------
    |
    | This option defines the default courier driver that will be used
    | when no driver is specified.
    |
    */
    'default' => env('COURIER_DEFAULT_DRIVER', 'steadfast'),

    /*
    |--------------------------------------------------------------------------
    | Courier Drivers
    |--------------------------------------------------------------------------
    |
    | Configuration for each supported courier driver.
    |
    | NOTE: Credentials should be loaded dynamically from your database
    | (delivery_services table) rather than using environment variables.
    |
    | To use database credentials:
    | 1. Store courier credentials in your delivery_services table
    | 2. Load them dynamically before creating a delivery request
    | 3. Pass the configuration array when creating courier instances
    |
    | Example:
    | $deliveryService = DeliveryService::find($serviceId);
    | $courier = Courier::driver($deliveryService->provider);
    | $result = $courier->createDeliveryRequest($data, $receipt, $deliveryService);
    |
    | The env() variables below are fallback defaults only and are not
    | recommended for production use. Use database storage instead.
    |
    */
    'drivers' => [
        'steadfast' => [
            'base_url' => env('STEADFAST_BASE_URL', 'https://portal.packzy.com/api/v1'),
            'api_key' => env('STEADFAST_API_KEY'),
            'secret_key' => env('STEADFAST_SECRET_KEY'),
        ],

        'pathao' => [
            'base_url' => env('PATHAO_BASE_URL', 'https://api-hermes.pathao.com'),
            'client_id' => env('PATHAO_CLIENT_ID'),
            'client_secret' => env('PATHAO_CLIENT_SECRET'),
            'username' => env('PATHAO_USERNAME'),
            'password' => env('PATHAO_PASSWORD'),
            'access_token' => env('PATHAO_ACCESS_TOKEN'),
            'refresh_token' => env('PATHAO_REFRESH_TOKEN'),
            'webhook_secret' => env('PATHAO_WEBHOOK_SECRET'),
            'environment' => env('PATHAO_ENVIRONMENT', 'production'),
            'token_cache_enabled' => env('PATHAO_TOKEN_CACHE_ENABLED', true),
            'token_refresh_enabled' => env('PATHAO_TOKEN_REFRESH_ENABLED', true),
            'token_refresh_buffer' => env('PATHAO_TOKEN_REFRESH_BUFFER', 300), // 5 minutes
        ],

        'redx' => [
            'base_url' => env('REDX_BASE_URL', 'https://openapi.redx.com.bd/v1.0.0-beta'),
            'access_token' => env('REDX_ACCESS_TOKEN'),
            'environment' => env('REDX_ENVIRONMENT', 'production'),
        ],

        'carrybee' => [
            'base_url' => env('CARRYBEE_BASE_URL', 'https://developers.carrybee.com'),
            'client_id' => env('CARRYBEE_CLIENT_ID'),
            'client_secret' => env('CARRYBEE_CLIENT_SECRET'),
            'client_context' => env('CARRYBEE_CLIENT_CONTEXT'),
            'environment' => env('CARRYBEE_ENVIRONMENT', 'production'),
        ],

        'paperfly' => [
            'base_url' => env('PAPERFLY_BASE_URL', 'https://api.paperfly.com.bd'),
            'merchant_username' => env('PAPERFLY_MERCHANT_USERNAME'),
            'merchant_password' => env('PAPERFLY_MERCHANT_PASSWORD'),
            'api_key' => env('PAPERFLY_API_KEY'),
            'webhook_secret' => env('PAPERFLY_WEBHOOK_SECRET'),
            'signature_verification_enabled' => env('PAPERFLY_SIGNATURE_VERIFICATION_ENABLED', true),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Circuit Breaker Configuration
    |--------------------------------------------------------------------------
    |
    | Configure circuit breaker to prevent cascading failures.
    |
    */
    'circuit_breaker' => [
        'failure_threshold' => env('COURIER_CIRCUIT_THRESHOLD', 5),
        'retry_timeout' => env('COURIER_CIRCUIT_TIMEOUT', 60),
        'storage' => env('COURIER_CIRCUIT_STORAGE', 'cache'), // 'cache' or 'database'
        'table_name' => env('COURIER_CIRCUIT_TABLE', 'circuit_breaker_states'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Connection Pool Configuration
    |--------------------------------------------------------------------------
    |
    | Configure HTTP client connection pooling for better performance.
    |
    */
    'connection_pool' => [
        'enabled' => env('COURIER_CONNECTION_POOL_ENABLED', true),
        'max_connections' => env('COURIER_CONNECTION_POOL_MAX', 10),
        'timeout' => env('COURIER_CONNECTION_POOL_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Request Timeouts
    |--------------------------------------------------------------------------
    |
    | Configure HTTP request timeouts in seconds.
    |
    */
    'timeouts' => [
        'http_request' => env('COURIER_HTTP_TIMEOUT', 30),
        'token_refresh' => env('COURIER_TOKEN_TIMEOUT', 30),
        'webhook' => env('COURIER_WEBHOOK_TIMEOUT', 30),
    ],

    /*
    |--------------------------------------------------------------------------
    | Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Configure automatic retry behavior for transient failures.
    | Individual couriers can override these defaults with their own
    | retry configuration in the drivers section below.
    |
    */
    'retry' => [
        'max_attempts' => env('COURIER_RETRY_MAX_ATTEMPTS', 3),
        'base_delay' => env('COURIER_RETRY_BASE_DELAY', 1000), // milliseconds
        'retry_on_statuses' => [429, 500, 502, 503, 504],
        'retry_on_exceptions' => [
            ConnectionException::class,
            ServerException::class,
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Per-Courier Retry Configuration
    |--------------------------------------------------------------------------
    |
    | Configure retry behavior for specific couriers.
    | If not specified, the global retry configuration above is used.
    |
    */
    'courier_retry' => [
        // 'steadfast' => [
        //     'max_attempts' => 5,
        //     'base_delay' => 500,
        // ],
        // 'pathao' => [
        //     'max_attempts' => 3,
        //     'base_delay' => 1000,
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Cache Configuration
    |--------------------------------------------------------------------------
    |
    | Configure caching for frequently accessed data.
    |
    */
    'cache' => [
        'enabled' => env('COURIER_CACHE_ENABLED', true),
        'ttl' => env('COURIER_CACHE_TTL', 3600), // seconds
    ],

    /*
    |--------------------------------------------------------------------------
    | Queue Configuration
    |--------------------------------------------------------------------------
    |
    | Configure queue for async operations.
    |
    */
    'queue' => [
        'connection' => env('COURIER_QUEUE_CONNECTION', null), // null = use default
        'queue' => env('COURIER_QUEUE_NAME', 'courier'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Webhook Configuration
    |--------------------------------------------------------------------------
    |
    | Configure webhook handling.
    |
    */
    'webhook' => [
        'signature_header' => env('COURIER_WEBHOOK_SIGNATURE_HEADER', 'X-Signature'),
        'signature_algorithm' => env('COURIER_WEBHOOK_SIGNATURE_ALGORITHM', 'sha256'),
        'timeout' => env('COURIER_WEBHOOK_TIMEOUT', 30), // seconds
        'signature_verification_enabled' => env('COURIER_WEBHOOK_SIGNATURE_VERIFICATION_ENABLED', true),
        'allowed_ips' => env('COURIER_WEBHOOK_ALLOWED_IPS'), // Comma-separated list of allowed IPs, null = allow all
        'rate_limiting' => [
            'max_attempts' => env('COURIER_WEBHOOK_RATE_LIMIT_MAX', 60), // Max requests per minute
            'decay_minutes' => env('COURIER_WEBHOOK_RATE_LIMIT_DECAY', 1),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Logging Configuration
    |--------------------------------------------------------------------------
    |
    | Configure logging behavior.
    |
    */
    'logging' => [
        'channel' => env('COURIER_LOG_CHANNEL', 'courier'),
        'level' => env('COURIER_LOG_LEVEL', 'info'),
        'include_sensitive_data' => env('COURIER_LOG_SENSITIVE', false),
        'include_correlation_id' => env('COURIER_LOG_CORRELATION_ID', true),
    ],
];
