<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Remote Server Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the remote server connection details for syncing content
    | and deploying to production.
    |
    */
    'remote' => [
        'host' => env('NETTT_REMOTE_HOST', 'vm06.nettt.nl'),
        'user' => env('NETTT_REMOTE_USER', 'nettt'),
        'port' => env('NETTT_REMOTE_PORT', 22222),
        'base_path' => env('NETTT_REMOTE_BASE', '/srv/www/sites'),
        'site_folder' => env('REMOTE_SITE_FOLDER'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Project Type
    |--------------------------------------------------------------------------
    |
    | Override automatic project type detection. Leave null for auto-detection.
    | Options: 'laravel', 'statamic'
    |
    */
    'project_type' => env('NETTT_PROJECT_TYPE'),

    /*
    |--------------------------------------------------------------------------
    | Owner and Group
    |--------------------------------------------------------------------------
    |
    | The owner and group for file permissions on the server.
    |
    */
    'owner' => env('NETTT_OWNER', 'nettt'),
    'group' => env('NETTT_GROUP', 'nettt'),

    /*
    |--------------------------------------------------------------------------
    | Shared Paths Configuration
    |--------------------------------------------------------------------------
    |
    | Additional paths to share between releases and sync from the remote
    | server. These are merged with the built-in defaults (see SharedPaths).
    |
    | Default statamic_paths: content, public/assets, resources/blueprints/forms,
    |   resources/forms, resources/users, users
    | Default statamic_storage_paths: storage/form_data, storage/forms
    | Default laravel_paths: storage/app/public
    |
    */
    'shared' => [
        'statamic_paths' => [],
        'statamic_storage_paths' => [],
        'laravel_paths' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Git Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the branch names used for releasing.
    |
    */
    'git' => [
        'main_branch' => env('NETTT_MAIN_BRANCH', 'main'),
        'develop_branch' => env('NETTT_DEVELOP_BRANCH', 'develop'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Envoyer Configuration
    |--------------------------------------------------------------------------
    |
    | Configure the Envoyer API connection for automated project setup
    | and domain management.
    |
    */
    'envoyer' => [
        'token' => env('ENVOYER_API_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Error Reporter
    |--------------------------------------------------------------------------
    |
    | Forwards uncaught exceptions to the Nettt errors service. Enabled by
    | default; only sends in production and staging environments. Endpoint,
    | timeout, ignored exceptions and redaction rules are hardcoded to keep
    | installations consistent.
    |
    */
    'error_reporter' => [
        'enabled' => env('NETTT_ERROR_REPORTER_ENABLED', true),
        'local_enabled' => env('NETTT_ERROR_REPORTER_LOCAL_ENABLED', false),
    ],
];
