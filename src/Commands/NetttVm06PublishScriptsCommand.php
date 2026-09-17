<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Commands;

use Illuminate\Console\Command;
use Nettt\NetttTools\Support\RemoteConnection;

use function Laravel\Prompts\error;
use function Laravel\Prompts\info;
use function Laravel\Prompts\warning;

final class NetttVm06PublishScriptsCommand extends Command
{
    protected $signature = 'nettt:vm06-publish-scripts
        {--dry-run : Show what would be uploaded without making any changes}';

    protected $description = 'Upload the vm06 site-management scripts (addsite, change-domain, removesite, create-db, replace-nginx-conf) to /home/nettt/ on vm06 with correct ownership and permissions.';

    private const HOST = 'vm06.nettt.nl';

    private const USER = 'nettt';

    private const PORT = 22222;

    private const REMOTE_DIR = '/home/nettt';

    private const SCRIPTS = [
        'addsite.sh',
        'change-domain.sh',
        'removesite.sh',
        'create-db.sh',
        'replace-nginx-conf.sh',
    ];

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $sourceDir = realpath(__DIR__.'/../../resources/vm06');

        if ($sourceDir === false) {
            error('Source directory resources/vm06 not found in the package.');

            return self::FAILURE;
        }

        $remote = new RemoteConnection(
            host: self::HOST,
            user: self::USER,
            port: self::PORT,
            basePath: self::REMOTE_DIR,
            siteFolder: null,
        );

        if ($dryRun) {
            warning('DRY-RUN MODE — no files will be uploaded.');
            $this->newLine();
        } else {
            info('Testing SSH connection to '.self::HOST.'...');
            if (! $remote->testConnection()) {
                error('Cannot establish SSH connection to '.self::HOST.'. Check your SSH key and ~/.ssh/config.');

                return self::FAILURE;
            }
            $this->line('✓ Connected as '.self::USER.'@'.self::HOST);
            $this->newLine();
        }

        foreach (self::SCRIPTS as $script) {
            $localPath = $sourceDir.DIRECTORY_SEPARATOR.$script;
            $remotePath = self::REMOTE_DIR.'/'.$script;

            if (! is_file($localPath)) {
                error("Missing local script: {$localPath}");

                return self::FAILURE;
            }

            if ($dryRun) {
                $this->line("would upload  {$script}  -> ".self::USER.'@'.self::HOST.":{$remotePath}");

                continue;
            }

            info("Uploading {$script}...");
            $upload = $remote->scpToRemote($localPath, $remotePath);
            if (! $upload->successful()) {
                error("Upload failed for {$script}: ".trim($upload->errorOutput()));

                return self::FAILURE;
            }

            $perms = $remote->executeRemoteCommand(sprintf(
                'sudo chown %s:%s %s && sudo chmod 755 %s',
                self::USER,
                self::USER,
                escapeshellarg($remotePath),
                escapeshellarg($remotePath),
            ));
            if (! $perms->successful()) {
                error("Failed to set ownership/permissions on {$script}: ".trim($perms->errorOutput()));

                return self::FAILURE;
            }

            $this->line("✓ {$script}  (".self::USER.':'.self::USER.', 0755)');
        }

        $this->newLine();
        if ($dryRun) {
            info('Dry-run complete. Re-run without --dry-run to publish.');
        } else {
            info('All vm06 site-management scripts are in sync with /home/nettt/.');
        }

        return self::SUCCESS;
    }
}
