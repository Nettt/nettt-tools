---
name: nettt-vm06-new-site
description: Full setup of a new project on vm06 with Envoyer. Creates the site on the server, configures Envoyer, and starts the first deployment. Always asks for explicit permission before each action.
---

# VM06 New Site Setup

⚠️ **WARNING: This is a PRODUCTION operation.** This skill makes changes to the vm06 web server and Envoyer. Read each step carefully and ALWAYS ask for confirmation before executing.

## Before you start

### Environment checks

1. **Verify you are in a LOCAL environment.** Read the `.env` file and check `APP_ENV`:
   ```bash
   grep '^APP_ENV=' .env
   ```
   If `APP_ENV=production` or `APP_ENV=staging`: **STOP IMMEDIATELY** with the message:
   ```
   ❌ BLOCKED: This skill may only be run from a LOCAL environment.
      You are currently in a production/staging environment.
      Switch to your local development setup and try again.
   ```

2. **Verify `ENVOYER_API_TOKEN` is present in `.env`:**
   ```bash
   grep '^ENVOYER_API_TOKEN=' .env
   ```
   If the token is NOT present or empty: **STOP IMMEDIATELY** with the message:
   ```
   ❌ BLOCKED: ENVOYER_API_TOKEN is missing from your .env file.

      Add the following line to your .env:
      ENVOYER_API_TOKEN=your-token-here

      You can create an API token at: https://envoyer.io/user/api
   ```
   NEVER proceed without a valid token.

### Show warning

Display the following warning to the user:

```
⚠️  VM06 NEW SITE SETUP
    This process creates a new site on vm06.nettt.nl and configures
    Envoyer for automatic deployments. Each step is shown first
    and requires your explicit permission.

    This is NOT the same as /nettt-release or /nettt-commit.
```

Ask: **"Do you want to proceed with creating a new site on vm06?"** — Only continue on an explicit "yes".

## Step 1: Gather project information

Automatically read as much information as possible from the current project:

1. **Repository**: Read the git remote URL: `git remote get-url origin`
   - Extract the repository name (e.g., `nettt/myproject.git` from `git@bitbucket.org:nettt/myproject.git`)
2. **Project slug**: Derive from the repository name (without `.git`, lowercase)
3. **Branch**: Read the main branch: `git branch -r --list 'origin/main' 'origin/master'` — use `main` as default
4. **Envoyer API token**: Read from `.env`: look for `ENVOYER_API_TOKEN`

Show a summary:

```
📋 Detected project information:
   Project slug:    {slug}
   Domain:          {slug}.n3ttt.nl
   Repository:      {repository}
   Branch:          {branch}
   Deployment path: /srv/www/sites/{slug}.n3ttt.nl
```

Ask the user:
- **Project type**: Statamic (default) or Laravel
- **PHP version**: php85 (default) or php83
- **Create database?**:
  - If **Laravel**: always yes, do not ask — inform the user: "Laravel project: database is always created."
  - If **Statamic**: ask, default yes
- **Is this summary correct?** — Allow adjusting values

**Database naming convention**: The database name is always `{slug}_cms`. For example, if the slug is `bestboats`, the database name is `bestboats_cms`.

## Step 2: Pre-flight checks

Execute these checks and show the result of each:

1. **Test SSH connection**:
   ```bash
   ssh -p 22222 nettt@vm06.nettt.nl "echo 'SSH OK'"
   ```
   Show: ✓ or ✗ with error message

2. **Domain does not exist on server yet**:
   ```bash
   ssh -p 22222 nettt@vm06.nettt.nl "test -d /srv/www/sites/{slug}.n3ttt.nl && echo 'EXISTS' || echo 'NOT_FOUND'"
   ```
   If `EXISTS`: **STOP** — "This domain already exists on vm06. Choose a different slug."

3. **Project does not exist in Envoyer yet**:
   ```bash
   curl -s -H "Authorization: Bearer {token}" -H "Accept: application/json" https://envoyer.io/api/projects
   ```
   Filter the response on `plain_repository` === `{repository}`. If found: **STOP** — "This project already exists in Envoyer."

4. **Envoyer API token works**:
   Use the response from check 3. If HTTP status is not 200: **STOP** — "Envoyer API token is invalid or expired."

Show a summary:
```
✓ SSH connection works
✓ Domain {slug}.n3ttt.nl does not exist yet
✓ Project not found in Envoyer
✓ API token valid
```

## Step 3: Create site on vm06

Show what will happen:
```
🖥️  SERVER ACTION:
    Command: sudo sh /home/nettt/addsite.sh {slug}.n3ttt.nl {slug}
    This creates: directory, nginx config, PHP-FPM pool, SSL certificate, cron job
```

Ask: **"May I create the site on vm06?"** — Wait for confirmation.

Execute:
```bash
ssh -p 22222 nettt@vm06.nettt.nl "sudo sh /home/nettt/addsite.sh {slug}.n3ttt.nl {slug}"
```

**Show the full output.** Check if the command was successful (exit code 0). On error: **STOP** and show the error message.

## Step 5: Create database (optional)

Only execute if the user chose "yes" for database creation.

Show:
```
🗄️  DATABASE ACTION:
    Command: sudo sh /home/nettt/create-db.sh {slug}_cms
    This creates: MySQL database, user and password
```

Ask: **"May I create the database?"** — Wait for confirmation.

Execute:
```bash
ssh -p 22222 nettt@vm06.nettt.nl "sudo sh /home/nettt/create-db.sh {slug}_cms"
```

**Show the full output.** Parse the DB credentials from the output (DB_DATABASE, DB_USERNAME, DB_PASSWORD) and save them for later use.

If it fails: show a warning but continue — the database can be created manually later.

## Step 6: Create Envoyer project

Show:
```
🚀 ENVOYER ACTION:
    Creating project "{slug}" with repository {repository}
```

Ask: **"May I create the Envoyer project?"** — Wait for confirmation.

Execute:
```bash
curl -s -X POST \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"{slug}","provider":"bitbucket","repository":"{repository}","branch":"{branch}","type":"laravel-5","retain_deployments":4,"composer":true,"composer_dev":true,"composer_quiet":false}' \
  https://envoyer.io/api/projects
```

Parse the project ID from the response. Show: "✓ Project created (ID: {project_id})"

On error: **STOP** and show the full API response.

## Step 7: Add server to Envoyer

Execute:
```bash
curl -s -X POST \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"VM06","connectAs":"nettt","host":"vm06.nettt.nl","port":"22222","phpVersion":"{php_version}","receivesCodeDeployments":true,"deploymentPath":"/srv/www/sites/{slug}.n3ttt.nl"}' \
  https://envoyer.io/api/projects/{project_id}/servers
```

Parse the server ID from the response. Show: "✓ Server VM06 added (ID: {server_id})"

## Step 8: SSH key exchange

1. **Retrieve the SSH key from Envoyer**:
   ```bash
   curl -s -H "Authorization: Bearer {token}" -H "Accept: application/json" \
     https://envoyer.io/api/projects/{project_id}/servers/{server_id}
   ```
   Parse `public_key` from the response.

2. Show:
   ```
   🔑 SSH KEY EXCHANGE:
       The following Envoyer SSH key will be added to vm06:
       {first 60 characters of key}...
   ```

3. Ask: **"May I add the SSH key to vm06?"** — Wait for confirmation.

4. Execute:
   ```bash
   ssh -p 22222 nettt@vm06.nettt.nl "echo '{public_key}' >> /home/nettt/.ssh/authorized_keys"
   ```

5. **Verify the connection in Envoyer**:
   ```bash
   curl -s -X POST \
     -H "Authorization: Bearer {token}" \
     -H "Accept: application/json" \
     https://envoyer.io/api/projects/{project_id}/servers/{server_id}/refresh
   ```

   Wait 5 seconds, then check status:
   ```bash
   curl -s -H "Authorization: Bearer {token}" -H "Accept: application/json" \
     https://envoyer.io/api/projects/{project_id}/servers/{server_id}
   ```
   Show the `connection_status`. If not "successful": show a warning.

## Step 9: Create deployment hooks

Execute (no extra confirmation needed, these are always identical):

Hook 1 — "Bash deploy" (after install new release):
```bash
curl -s -X POST \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"Bash deploy","script":"cd {{ release }}\n\nphp artisan nettt:start --deploy","runAs":"nettt","actionId":2,"timing":"after","servers":[{server_id}]}' \
  https://envoyer.io/api/projects/{project_id}/hooks
```

Hook 2 — "Invalidate and warm cache" (after activate new release):
```bash
curl -s -X POST \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"Invalidate and warm cache","script":"cd {{ release }}\n\nphp artisan nettt:start --optimize","runAs":"nettt","actionId":4,"timing":"after","servers":[{server_id}]}' \
  https://envoyer.io/api/projects/{project_id}/hooks
```

Show: "✓ 2 deployment hooks created"

## Step 10: Set environment in Envoyer

Build the production `.env` by reading the **local `.env`** and adjusting it:

1. Read the local `.env` file
2. **Remove** development-only variables:
   - `DEBUGBAR_*`, `TELESCOPE_*`, `IGNITION_*`, `VITE_*`, `MIX_*`, `HERD_*`, `REVERB_*`
   - `ENVOYER_API_TOKEN`
   - Default framework vars that don't need overriding: `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL`, `BROADCAST_CONNECTION`, `FILESYSTEM_DISK`, `QUEUE_CONNECTION`, `SESSION_DRIVER`, `SESSION_LIFETIME`, `MEMCACHED_HOST`, `REDIS_HOST`, `REDIS_PASSWORD`, `REDIS_PORT`, `CACHE_STORE`, `CACHE_PREFIX`
   - Empty values
3. **Override** for production:
   - `APP_ENV=production`
   - `APP_DEBUG=false`
   - `APP_URL=https://{slug}.n3ttt.nl`
   - `REMOTE_SITE_FOLDER={slug}.n3ttt.nl`
   - If DB was created: replace `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` with the remote credentials
4. **Keep** all other project-specific variables (API keys, mail settings, etc.)

Show the generated `.env` content to the user.

Ask the user for an encryption key (default: `test`).

Ask: **"May I set this environment in Envoyer?"** — Wait for confirmation.

Execute:
```bash
curl -s -X PUT \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"key":"{encryption_key}","contents":"{env_content}","servers":[{server_id}]}' \
  https://envoyer.io/api/projects/{project_id}/environment
```

## Step 10b: Update local .env and .env.example

Add or update `REMOTE_SITE_FOLDER={slug}.n3ttt.nl` in both the local `.env` and `.env.example` files:
- If `REMOTE_SITE_FOLDER` already exists: replace the value
- If it doesn't exist: append it to the file

Show: "✓ REMOTE_SITE_FOLDER set in .env and .env.example"

## Step 11: First deployment

Show:
```
🚀 FIRST DEPLOYMENT:
    This starts the initial deployment that creates the directory structure on the server.
```

Ask: **"May I start the first deployment?"** — Wait for confirmation.

Execute:
```bash
curl -s -X POST \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"from":"branch","branch":"{branch}"}' \
  https://envoyer.io/api/projects/{project_id}/deployments
```

Show: "✓ Deployment started — check status at: https://envoyer.io/projects/{project_id}"

## Step 11b: Push content to production

**Wait for the first deployment to finish before proceeding.** Check the deployment status:
```bash
curl -s -H "Authorization: Bearer {token}" -H "Accept: application/json" \
  https://envoyer.io/api/projects/{project_id}/deployments
```
Wait until `last_deployment_status` is `finished`.

Once the deployment is finished, ask: **"Push local content to production now? This pushes database and files."**

If yes:

### For Laravel projects: push database first
```bash
# Dump local database
mysqldump -u {local_db_user} {local_db_name} --single-transaction --quick > /tmp/push_db.sql

# Upload to server
scp -P 22222 /tmp/push_db.sql nettt@vm06.nettt.nl:/tmp/push_db.sql

# Import on server
ssh -p 22222 nettt@vm06.nettt.nl "DB_DATABASE=$(grep -oP '^DB_DATABASE=\K.*' /srv/www/sites/{slug}.n3ttt.nl/shared/.env) && sudo mysql \$DB_DATABASE < /tmp/push_db.sql"

# Cleanup
rm /tmp/push_db.sql
ssh -p 22222 nettt@vm06.nettt.nl "rm /tmp/push_db.sql"
```

### Push files (all project types)
```bash
rsync -az --itemize-changes --human-readable --progress \
  --exclude ".gitignore" --exclude ".gitkeep" \
  -e "ssh -p 22222" \
  storage/app/public/ nettt@vm06.nettt.nl:/srv/www/sites/{slug}.n3ttt.nl/shared/storage/app/public/
```

For **Statamic** projects, also push content directories:
```bash
rsync -az --itemize-changes --human-readable --progress \
  --exclude ".gitignore" --exclude ".gitkeep" \
  -e "ssh -p 22222" \
  content/ nettt@vm06.nettt.nl:/srv/www/sites/{slug}.n3ttt.nl/shared/content/
```

**Show the full output of each command.**

## Step 12: Enable push-to-deploy

Ask: **"Enable push-to-deploy? (every push to {branch} triggers a deployment)"**

If yes:
```bash
curl -s -X PUT \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"push_to_deploy":true}' \
  https://envoyer.io/api/projects/{project_id}/source
```

## Step 13: Summary

Show a complete overview:

```
✅ SITE SETUP COMPLETED

   Site URL:        https://{slug}.n3ttt.nl
   Envoyer:         https://envoyer.io/projects/{project_id}
   Server:          VM06 (ID: {server_id})
   Deployment path: /srv/www/sites/{slug}.n3ttt.nl
```

If DB credentials are available:
```
   Database:        {db_database}
   DB user:         {db_username}
   DB password:     {db_password}
```

Finally show:
```
📌 NEXT STEPS:
   1. Wait for the first deployment to finish in Envoyer
   2. Push local content: php artisan nettt:start → Push content
   3. Add extra environment variables in Envoyer if needed
```

## Error handling

On ANY error:
1. **STOP** immediately
2. Show the full error message
3. Show a summary of what HAS already been done, so the user knows what might need to be rolled back
4. NEVER continue automatically after an error

## Important rules

- **ALWAYS** ask for confirmation before server and Envoyer changes
- **NEVER** continue automatically if a step fails
- **NEVER** run from a production environment
- **NEVER** run without a valid ENVOYER_API_TOKEN
- **ALWAYS** show full command output (no spinners or hidden output)
- This script only modifies the specified site — it does not touch other sites on the server
