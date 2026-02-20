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
    | Deployment Target
    |--------------------------------------------------------------------------
    |
    | Override automatic deployment target detection. Leave null for auto-detection.
    | Options: 'self-hosted', 'laravel-cloud'
    |
    */
    'deployment_target' => env('NETTT_DEPLOYMENT_TARGET'),

    /*
    |--------------------------------------------------------------------------
    | Laravel Cloud Configuration
    |--------------------------------------------------------------------------
    |
    | Configure Laravel Cloud bucket and database connection details for syncing
    | content and assets when using Laravel Cloud as deployment target.
    |
    */
    'laravel_cloud' => [
        'bucket' => [
            'name' => env('LARAVEL_CLOUD_BUCKET_NAME'),
            'region' => env('LARAVEL_CLOUD_BUCKET_REGION', 'eu-central-1'),
            'endpoint' => env('LARAVEL_CLOUD_BUCKET_ENDPOINT'),
            'access_key' => env('LARAVEL_CLOUD_BUCKET_ACCESS_KEY'),
            'secret_key' => env('LARAVEL_CLOUD_BUCKET_SECRET_KEY'),
        ],
        'database' => [
            'url' => env('LARAVEL_CLOUD_DATABASE_URL'),
        ],
    ],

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
    | Default storage_paths: storage/form_data, storage/forms
    | Default laravel_paths: storage/app/public
    |
    */
    'shared' => [
        'statamic_paths' => [],
        'storage_paths' => [],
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
    | Backup Configuration
    |--------------------------------------------------------------------------
    |
    | Configure backup settings for sync operations.
    |
    */
    'backup' => [
        'directory' => 'backups',
        'prefix' => 'devsync',
    ],
];
