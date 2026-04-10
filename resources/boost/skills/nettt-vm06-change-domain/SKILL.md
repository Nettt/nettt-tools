---
name: nettt-vm06-change-domain
description: Change the domain of an existing project on vm06 (e.g., from test.n3ttt.nl to www.client.com). Updates server configuration and Envoyer. Always asks for explicit permission.
---

# VM06 Change Domain

⚠️ **WARNING: This is a PRODUCTION operation.** This skill modifies server configuration (nginx, PHP-FPM, SSL, cron) and Envoyer settings for an existing project. Each step requires explicit permission.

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
⚠️  VM06 DOMAIN CHANGE
    This process changes the domain of an existing project on vm06.
    Nginx, PHP-FPM, SSL certificates, cron jobs and Envoyer will be updated.
    Each step requires your explicit permission.

    This is NOT the same as /nettt-release or /nettt-commit.
```

Ask: **"Do you want to proceed with changing a domain on vm06?"** — Only continue on an explicit "yes".

## Step 1: Gather information

1. **Read the current domain from `.env`:**
   ```bash
   grep '^REMOTE_SITE_FOLDER=' .env
   ```
   If this value exists, suggest it as the old domain.

2. Ask the user:
   - **Old domain**: e.g., `desaer.n3ttt.nl` (pre-fill with REMOTE_SITE_FOLDER if available)
   - **New domain**: e.g., `www.desaer.be`

3. Show a summary:
   ```
   📋 Domain change:
      From: {old_domain}
      To:   {new_domain}

      Server changes:
      - Directory:  /srv/www/sites/{old_domain} → /srv/www/sites/{new_domain}
      - Nginx:      {old_domain}.conf → {new_domain}.conf
      - PHP-FPM:    {old_domain}.conf → {new_domain}.conf
      - SSL:        New certificate for {new_domain}
      - Cron:       Paths updated
   ```

## Step 2: Pre-flight checks

Execute these checks and show the result of each:

1. **Test SSH connection**:
   ```bash
   ssh -p 22222 nettt@vm06.nettt.nl "echo 'SSH OK'"
   ```

2. **Old domain exists on server**:
   ```bash
   ssh -p 22222 nettt@vm06.nettt.nl "test -d /srv/www/sites/{old_domain} && echo 'EXISTS' || echo 'NOT_FOUND'"
   ```
   If `NOT_FOUND`: **STOP** — "{old_domain} does not exist on vm06."

3. **New domain does NOT exist on server yet**:
   ```bash
   ssh -p 22222 nettt@vm06.nettt.nl "test -d /srv/www/sites/{new_domain} && echo 'EXISTS' || echo 'NOT_FOUND'"
   ```
   If `EXISTS`: **STOP** — "{new_domain} already exists on vm06."

4. **Find Envoyer project**:
   ```bash
   curl -s -H "Authorization: Bearer {token}" -H "Accept: application/json" https://envoyer.io/api/projects
   ```
   Find the project where a server's `deployment_path` matches `/srv/www/sites/{old_domain}` (ignore trailing slashes when comparing).

   If found: show "✓ Envoyer project found: {name} (ID: {id})"
   If not found: show "⚠️ No Envoyer project found for this domain. Envoyer will not be updated."

   Save the project, project ID, server object, and server ID for later use.

Show summary:
```
✓ SSH connection works
✓ {old_domain} exists on server
✓ {new_domain} does not exist yet
✓/⚠️ Envoyer project status
```

## Step 3: Change domain on server

Show what will happen:
```
🖥️  SERVER ACTION:
    Command: sudo sh /home/nettt/change-domain.sh {old_domain} {new_domain}

    This changes:
    - Directory name
    - Nginx configuration (server_name, root path, log paths)
    - PHP-FPM pool configuration
    - SSL certificate (new certificate via Let's Encrypt)
    - Cron job paths
```

Ask: **"May I change the domain on vm06? This is the most critical step."** — Wait for confirmation.

Execute:
```bash
ssh -p 22222 nettt@vm06.nettt.nl "sudo sh /home/nettt/change-domain.sh {old_domain} {new_domain}"
```

**Show the full output.** Check exit code.

On error: **STOP IMMEDIATELY**. Show the error message. The server may be in an inconsistent state — advise the user to log in manually and verify.

On success: show "✓ Domain changed on server: {old_domain} → {new_domain}"

## Step 5: Update Envoyer

Only execute if an Envoyer project was found in Step 2.

### 5a: Update deployment path

Show:
```
🚀 ENVOYER ACTION:
    Changing deployment path from:
    /srv/www/sites/{old_domain}
    to:
    /srv/www/sites/{new_domain}
```

Ask: **"May I update the Envoyer deployment path?"** — Wait for confirmation.

Execute (use all existing server values + the new path):
```bash
curl -s -X PUT \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"{server_name}","connectAs":"{connect_as}","host":"{ip_address}","port":"{port}","phpVersion":"{php_version}","receivesCodeDeployments":{receives_code},"deploymentPath":"/srv/www/sites/{new_domain}"}' \
  https://envoyer.io/api/projects/{project_id}/servers/{server_id}
```

### 5b: Update monitor URL

```bash
curl -s -X PUT \
  -H "Authorization: Bearer {token}" \
  -H "Accept: application/json" \
  -H "Content-Type: application/json" \
  -d '{"name":"{project_name}","monitor":"https://{new_domain}"}' \
  https://envoyer.io/api/projects/{project_id}
```

Show: "✓ Envoyer updated (deployment path + monitor URL)"

## Step 6: Update local and remote .env

Show:
```
📌 ACTION ITEMS — these still need to be updated:

   1. LOCAL .env:
      Change REMOTE_SITE_FOLDER={old_domain}
      to     REMOTE_SITE_FOLDER={new_domain}

   2. ENVOYER ENVIRONMENT:
      Go to https://envoyer.io/projects/{project_id}
      → Manage Environment
      Change REMOTE_SITE_FOLDER to {new_domain}
      Change APP_URL to https://{new_domain}
```

Ask: **"Shall I update REMOTE_SITE_FOLDER in your local .env?"**

If yes: update the `.env` file:
- Replace `REMOTE_SITE_FOLDER={old_domain}` with `REMOTE_SITE_FOLDER={new_domain}`
- If there is also an `APP_URL` containing the old domain, offer to update that too

## Step 7: Summary

```
✅ DOMAIN CHANGE COMPLETED

   From:          {old_domain}
   To:            {new_domain}
   Site URL:      https://{new_domain}
   Envoyer:       https://envoyer.io/projects/{project_id}

   Completed steps:
   1. ✓ Domain changed on vm06 (directory, nginx, php-fpm, ssl, cron)
   2. ✓/⚠️ Envoyer deployment path updated
   3. ✓/⚠️ Envoyer monitor URL updated
   4. ✓/⚠️ Local .env updated

   ⚠️  DON'T FORGET:
   - Update Envoyer environment (REMOTE_SITE_FOLDER + APP_URL)
   - Test the site at https://{new_domain}
```

## Error handling

On ANY error:
1. **STOP** immediately
2. Show the full error message
3. Show a summary of what HAS already been done
4. On an error in Step 4 (server change): advise the user to check the situation via SSH
5. NEVER continue automatically after an error

## Important rules

- **ALWAYS** ask for confirmation before server and Envoyer changes
- **NEVER** continue automatically if a step fails
- **NEVER** run from a production environment
- **NEVER** run without a valid ENVOYER_API_TOKEN
- **ALWAYS** show full command output
- This script only modifies the specified domain — it does not touch other sites on the server
