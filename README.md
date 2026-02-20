# Nettt Tools

Deployment scripts and AI skills for Laravel and Statamic projects.

## Requirements

- PHP 8.2+
- Laravel 12+
- Laravel Prompts 0.3+

## Installation

### Step 1: Require Package

```bash
composer require nettt/nettt-tools
```

### Step 2: Run Install Command

Always run the install command after requiring the package:

```bash
php artisan nettt:install
```

This command will:
- Offer to install [Laravel Boost](https://laravel.com/docs/12.x/boost) for AI-assisted development
- Remove legacy shell scripts (Statamic projects only)
- Publish the configuration file
- Add automatic post-update hook to composer scripts
- Run `boost:install` as the final step

### Options

```bash
# Skip confirmation prompts
php artisan nettt:install --force

# Keep backup copies of removed files
php artisan nettt:install --keep-backups
```

## Usage

### Interactive Mode

```bash
php artisan nettt:start
```

This will show a menu based on your environment:

**Local Environment:**
- Start development (update dependencies & run build)
- Pull content/database from production
- Push content to production (Statamic only)
- Publish AI skills

**Production Environment:**
- Run deployment tasks
- Run optimization tasks

### Command Options

```bash
# Run development tasks directly
php artisan nettt:start --dev

# Run deployment tasks (production only)
php artisan nettt:start --deploy

# Run optimization tasks (production only)
php artisan nettt:start --optimize

# Publish AI skills to .ai/skills
php artisan nettt:start --install-skills
```

## Features

### Start Development (Local Only)

Quickly starts your development environment by running:

1. `composer update` - Updates PHP dependencies (also triggers `boost:update` via post-update hook)
2. `npm update` - Updates Node.js dependencies
3. `npm run build` - Builds frontend assets

### Pull Content (Local Only)

Syncs content from production to your local environment:

- **Statamic:** Syncs content, assets, forms, blueprints, and users
- **Laravel:** Syncs storage and optionally imports the database

Works with both deployment targets:
- **Self-Hosted:** Uses SSH/rsync to sync files and remote database dump
- **Laravel Cloud:** Uses S3 bucket sync and direct MySQL connection

A backup is created before syncing.

### Push Content (Local Only, Statamic Only)

Pushes local content to production. This is useful when you've made content changes locally that need to go to production.

**Warning:** This is a destructive operation that overwrites production content!

- Creates a remote backup before pushing (self-hosted only)
- Syncs local content directories to production
- Clears the remote Statamic stache (self-hosted only)
- Requires double confirmation to proceed

Works with both deployment targets:
- **Self-Hosted:** Uses SSH/rsync to push files
- **Laravel Cloud:** Uses S3 bucket upload

### Deployment (Production Only)

Handles deployment tasks based on project type:

**Statamic:**
- Links shared directories (content, assets, forms, users)
- Fixes permissions
- Runs npm install and build
- Runs deployment tests

**Laravel:**
- Runs database migrations
- Clears caches
- Runs npm install and build
- Runs deployment tests

### Optimization (Production Only)

Caches configuration, routes, and views. For Statamic projects with static caching enabled, it also warms the cache.

### Publish AI Skills

Publishes AI skills to your project's `.ai/skills/` directory for use with Claude Code or similar tools.

## Configuration

### Self-Hosted (Default)

Add the following environment variables to your `.env` file:

```env
# Remote server configuration
NETTT_REMOTE_HOST=vm06.nettt.nl
NETTT_REMOTE_USER=nettt
NETTT_REMOTE_PORT=22222
NETTT_REMOTE_BASE=/srv/www/sites
REMOTE_SITE_FOLDER=your-site-folder

# Optional: Override auto-detection
NETTT_PROJECT_TYPE=statamic  # or 'laravel'
NETTT_DEPLOYMENT_TARGET=self-hosted  # or 'laravel-cloud'

# Git branches
NETTT_MAIN_BRANCH=main
NETTT_DEVELOP_BRANCH=develop
```

### Laravel Cloud

For projects deployed to Laravel Cloud, configure the bucket and database connection:

```env
# Deployment target
NETTT_DEPLOYMENT_TARGET=laravel-cloud

# Laravel Cloud Bucket (for asset sync)
LARAVEL_CLOUD_BUCKET_NAME=your-bucket-name
LARAVEL_CLOUD_BUCKET_REGION=eu-central-1
LARAVEL_CLOUD_BUCKET_ENDPOINT=https://s3.eu-central-1.amazonaws.com
LARAVEL_CLOUD_BUCKET_ACCESS_KEY=your-access-key
LARAVEL_CLOUD_BUCKET_SECRET_KEY=your-secret-key

# Laravel Cloud Database (for database sync)
LARAVEL_CLOUD_DATABASE_URL=mysql://user:password@host:3306/database
```

Laravel Cloud requires the AWS SDK:

```bash
composer require aws/aws-sdk-php
```

## Automatic Post-Update Hook

After running `nettt:install` or `nettt:start --dev`, your project's `composer.json` will include a post-update hook that automatically runs `nettt:update` after each `composer update`.

The `nettt:update` command runs `boost:update` to keep your AI tooling in sync. It skips this if `boost:update` is already in your `post-update-cmd` scripts.

## Shared Paths Configuration

The following paths are synced/shared by default:

**Statamic:**
- `content`
- `public/assets`
- `resources/blueprints/forms`
- `resources/forms`
- `users`

**Storage:**
- `storage/form_data`
- `storage/forms`

**Laravel:**
- `storage/app/public`

You can customize these in the config file.

## Project Type Detection

The package automatically detects whether your project is Laravel or Statamic by checking:

1. The `NETTT_PROJECT_TYPE` environment variable
2. The presence of `statamic/cms` in `composer.json`
3. The `Statamic\Statamic` class

## Deployment Target Detection

The package supports two deployment targets:

| Target | Description |
|--------|-------------|
| `self-hosted` | Traditional SSH/rsync to your own server (default) |
| `laravel-cloud` | S3 bucket sync and direct MySQL for Laravel Cloud |

Detection order:

1. The `NETTT_DEPLOYMENT_TARGET` environment variable
2. Auto-detection based on Laravel Cloud configuration (bucket or database URL)
3. Falls back to `self-hosted`

## Legacy Files Removed (Statamic)

The following files are replaced by nettt-tools functionality:

| Legacy File | Replaced By |
|-------------|-------------|
| `scripts/deploy.sh` | `DeploymentService` |
| `scripts/pullcontent.sh` | `SyncService::pull()` |
| `scripts/pushcontent.sh` | `SyncService::push()` |
| `scripts/commit.sh` | Removed (no replacement) |
| `scripts/dev.sh` | `nettt:start` dev option |
| `nettt` | `php artisan nettt:start` |

## License

MIT
