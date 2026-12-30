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
    | Deployment Configuration
    |--------------------------------------------------------------------------
    |
    | Timeouts are expressed in seconds. Invalid or non-positive values fall
    | back to the safe default in DeploymentService.
    |
    */
    'deployment' => [
        'npm_install_timeout' => env('NETTT_DEPLOY_NPM_INSTALL_TIMEOUT', 900),
        'npm_build_timeout' => env('NETTT_DEPLOY_NPM_BUILD_TIMEOUT', 900),
        'tests_timeout' => env('NETTT_DEPLOY_TESTS_TIMEOUT', 900),
        'artisan_timeout' => env('NETTT_DEPLOY_ARTISAN_TIMEOUT', 900),

        // Statamic sites deployed as an Envoyer release keep their Stache in
        // <release>/bootstrap/cache/stache instead of the storage/ directory all
        // releases share, so warming a new release never touches the live one.
        // Ignored when statamic.stache.cache_store is set by the project.
        'per_release_stache' => env('NETTT_PER_RELEASE_STACHE', true),
    ],

    /*
    |--------------------------------------------------------------------------
    | Envoyer Configuration
    |--------------------------------------------------------------------------
    |
    | Envoyer is reached through the Nettt MCP with a personal key from the
    | macOS keychain: store it once per Mac with `php artisan nettt:mcp-key`.
    | The token below is the old route, only used without a personal key, and
    | will be removed. Do not add it to new projects.
    |
    */
    'envoyer' => [
        'token' => env('ENVOYER_API_TOKEN'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Uploads
    |--------------------------------------------------------------------------
    |
    | Refuses every uploaded file with a PHP extension anywhere in its original
    | name (photo.php.jpg) before it is stored. Active without configuration,
    | also when a published config file misses this key. There is no env
    | variable on purpose: switching it off has to be a committed change.
    |
    */
    'uploads' => [
        'block_php_extensions' => true,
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

        // Catches fatal/process-terminating errors (e.g. memory exhaustion) that
        // never reach the after-response delivery, and sends them synchronously
        // from a shutdown handler. Fully guarded: a failure here can never break
        // the request. On an out-of-memory fatal it raises memory_limit upward
        // (never below the server's value) only enough to build and send the report.
        'fatal_handler' => env('NETTT_ERROR_REPORTER_FATAL_HANDLER', true),

        // Reports server-side HTTP exceptions (5xx) and 413 Payload Too Large,
        // which Laravel ignores by default. OFF by default: enabling it calls
        // $handler->stopIgnoring(HttpException::class), which also makes Laravel
        // LOG every 4xx (incl. 404/405) to the project log — our reporter still
        // filters those out, but the extra log volume is a deliberate trade-off.
        'report_http_exceptions' => env('NETTT_ERROR_REPORTER_HTTP_EXCEPTIONS', false),

        // Deployed git commit sent along with error reports so the error server
        // can tell whether an error predates the current release. When empty the
        // reporter reads .git/HEAD (Envoyer clones per release) or falls back to
        // Composer's root package reference.
        'release_commit' => env('NETTT_RELEASE_COMMIT'),
    ],
];
