<?php

declare(strict_types=1);

namespace Nettt\NetttTools\Support;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\ConfigurationUrlParser;
use InvalidArgumentException;

final class DevelopmentMail
{
    public const WARNING = 'De mailinstelling verwijst naar een lokale SMTP-server of mailvanger. Formulieren kunnen hierdoor geen mail versturen. Controleer de mailinstellingen.';

    public static function isConfigured(): bool
    {
        $legacy = config('mail.driver');
        $mailer = $legacy ? (array) config('mail') : (array) config('mail.mailers.'.config('mail.default'));

        if ($legacy) {
            $mailer['transport'] = $legacy;
        }

        return self::usesDevelopmentSmtp($mailer);
    }

    public static function usesRemoteDevelopmentSmtp(RemoteConnection $remote, string $releasePath): ?bool
    {
        // Read the deployed environment without booting the app or returning a mail URL or credentials over SSH.
        $readSettings = <<<'PHP'
            require 'vendor/autoload.php';

            $env = Dotenv\Dotenv::parse(file_get_contents('.env'));
            $mailer = [
                'transport' => $env['MAIL_MAILER'] ?? $env['MAIL_DRIVER'] ?? null,
                'host' => $env['MAIL_HOST'] ?? '127.0.0.1',
                'port' => $env['MAIL_PORT'] ?? null,
            ];

            if ($mailer['transport'] === 'smtp' && ! empty($env['MAIL_URL'])) {
                $resolved = (new Illuminate\Support\ConfigurationUrlParser)
                    ->parseConfiguration(['url' => $env['MAIL_URL'], ...$mailer]);
                $mailer['transport'] = $resolved['driver'] ?? $mailer['transport'];
                $mailer['host'] = $resolved['host'];
                $mailer['port'] = $resolved['port'];
            }

            echo json_encode($mailer, JSON_THROW_ON_ERROR);
            PHP;

        $command = 'cd '.escapeshellarg($releasePath).' && php -d display_errors=0 -d log_errors=0 -r '.escapeshellarg($readSettings);

        try {
            $result = $remote->executeRemoteCommand($command);
        } catch (ProcessTimedOutException) {
            return null;
        }

        $mailer = $result->successful() ? json_decode($result->output(), true) : null;

        return is_array($mailer) ? self::usesDevelopmentSmtp($mailer) : null;
    }

    /**
     * @param  array<string, mixed>  $mailer
     */
    public static function usesDevelopmentSmtp(array $mailer): bool
    {
        if (is_string($mailer['url'] ?? null) && $mailer['url'] !== '') {
            try {
                $mailer = (new ConfigurationUrlParser)->parseConfiguration($mailer);
            } catch (InvalidArgumentException) {
                return false;
            }
        }

        if (! in_array($mailer['driver'] ?? $mailer['transport'] ?? null, ['smtp', 'smtps'], true)) {
            return false;
        }

        if (! is_string($mailer['host'] ?? null)) {
            return false;
        }

        $host = strtolower(trim($mailer['host'], "[] .\t\n\r"));
        $name = explode('.', $host, 2)[0];

        if (in_array($name, ['mailpit', 'mailhog', 'mailcatcher', 'maildev', 'smtp4dev'], true)
            || in_array($host, ['smtp.mailtrap.io', 'sandbox.smtp.mailtrap.io'], true)) {
            return true;
        }

        // Port 25 is also used by real local relays, such as Postfix.
        if (in_array($mailer['port'] ?? null, [25, '25'], true)) {
            return false;
        }

        if ($host === 'localhost' || str_ends_with($host, '.localhost')) {
            return true;
        }

        $address = inet_pton($host);

        if ($address === false) {
            return false;
        }

        return $address === inet_pton('::1')
            || (strlen($address) === 4 && str_starts_with($address, "\x7f"))
            || str_starts_with($address, substr(inet_pton('::ffff:127.0.0.0'), 0, 13));
    }
}
