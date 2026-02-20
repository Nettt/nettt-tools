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

**Important:** Always run the install command after requiring the package. This is the standard procedure for both new and existing projects.

```bash
php artisan nettt:install
```

This command will:
- Remove any legacy shell scripts (if present)
- Publish the configuration file
- Set up the project for nettt-tools
- Add automatic post-update hook to composer scripts

## Automatic Post-Update Hook

After running `nettt:install` or `nettt:start --dev`, your project's `composer.json` will include a post-update hook that automatically runs `nettt:update` after each `composer update`.

The `nettt:update` command runs Laravel Boost update to keep your AI tooling in sync.

### Manual Setup

If you prefer to add this manually, add to your project's `composer.json`:

```json
"scripts": {
    "post-update-cmd": [
        "@php artisan nettt:update --ansi || true"
    ]
}
```

The `|| true` ensures composer doesn't fail if the artisan command fails (e.g., in CI or production).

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

**Note:** Laravel Cloud requires the AWS SDK. Install it with:

```bash
composer require aws/aws-sdk-php
```

An example configuration file is available at `.env.laravel-cloud.example`.

## Usage

### Interactive Mode

```bash
php artisan nettt:start
```

This will show a menu based on your environment:

**Local Environment:**
- Start development (update dependencies & run dev)
- Pull content/database from production
- Push content to production (Statamic only)
- Create a new release
- Publish AI skills

**Production Environment:**
- Run deployment tasks
- Run optimization tasks

### Command Options

Skip the menu and run specific tasks directly:

```bash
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

1. `composer update` - Updates PHP dependencies
2. `npm update` - Updates Node.js dependencies
3. `npm run dev` - Starts the development server (Vite)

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

### Create Release (Local Only)

Automates the git release workflow:

1. Select version bump type (patch, minor, major)
2. Merges develop into main
3. Creates and pushes a version tag
4. Merges main back into develop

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

**Available Skills:**

| Skill | Description |
|-------|-------------|
| `agent-browser` | Browser automation using Playwright for web testing and interactions |
| `frontend-design` | Guidelines for creating distinctive, high-quality frontend interfaces |
| `nettt-commit` | Commit workflow for Nettt projects with changelog entries |
| `nettt-offer` | Generate professional website, webshop, or custom app offers |
| `nettt-php-guidelines` | PHP coding guidelines specific to Nettt projects |
| `nettt-statamic-6-upgrade` | Safe upgrade guide from Statamic 5 to 6 with all breaking changes |
| `nettt-upgrade` | Safe Laravel/package upgrade workflow with validation and rollback |
| `php-guidelines-from-spatie` | PHP and Laravel best practices from Spatie |
| `seo-audit` | Technical SEO audit and diagnostics |
| `web-design-guidelines` | Web Interface Guidelines for UI compliance |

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

### Sync Methods by Target

| Target | Assets | Database |
|--------|--------|----------|
| Self-Hosted | SSH/rsync | Remote dump via SSH |
| Laravel Cloud | S3 bucket sync | Direct MySQL connection |

## The Install Command

The `nettt:install` command is the standard first step when adding nettt-tools to any project. Always run it after requiring the package:

```bash
php artisan nettt:install
```

### What It Does

**For all projects:**
- Updates dependencies (`composer update`, `npm update`, `npm run build`)
- Offers to install [Laravel Boost](https://laravel.com/docs/12.x/boost) for AI-assisted development
- If you decline Laravel Boost, offers to publish AI skills to `.ai/skills`
- Publishes the configuration file

**For Statamic projects:**
- Removes legacy shell scripts (`scripts/deploy.sh`, `scripts/pullcontent.sh`, etc.)
- Removes the `nettt` menu launcher
- Removes the `githooks/` directory
- Updates `deploy.sh` for Envoyer compatibility

**For Laravel projects:**
- Legacy file removal is not yet implemented (coming soon)

### Options

```bash
# Skip confirmation prompts
php artisan nettt:install --force

# Keep backup copies of removed files
php artisan nettt:install --keep-backups
```

### Legacy Files Removed (Statamic)

The following files are replaced by nettt-tools functionality:

| Legacy File | Replaced By |
|-------------|-------------|
| `scripts/deploy.sh` | `DeploymentService` |
| `scripts/pullcontent.sh` | `SyncService::pull()` |
| `scripts/pushcontent.sh` | `SyncService::push()` |
| `scripts/commit.sh` | Removed (no replacement) |
| `scripts/dev.sh` | `nettt:start` → "Start development" |
| `nettt` | `php artisan nettt:start` |

## License

MIT
