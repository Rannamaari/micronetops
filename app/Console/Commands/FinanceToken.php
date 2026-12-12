<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

/**
 * Create (or show / rotate) the read-only token for GET /api/finance/snapshot.
 *
 *   php artisan finance:token            Create a token if none exists
 *   php artisan finance:token --show     Print the full current token
 *   php artisan finance:token --rotate   Replace the token (old one stops working)
 *
 * This token can only read the finance snapshot. It cannot create, change or delete anything.
 */
class FinanceToken extends Command
{
    protected $signature = 'finance:token {--show : Print the full token} {--rotate : Replace the existing token}';

    protected $description = 'Create, show or rotate the read-only FINANCE_READ_TOKEN';

    public function handle(): int
    {
        $envPath = base_path('.env');

        if (! is_file($envPath) || ! is_writable($envPath)) {
            $this->error('.env not found or not writable: '.$envPath);

            return self::FAILURE;
        }

        $env = file_get_contents($envPath);
        $current = preg_match('/^FINANCE_READ_TOKEN=(.*)$/m', $env, $m) ? trim($m[1], " \t\"'") : '';

        if ($current !== '' && ! $this->option('rotate')) {
            if ($this->option('show')) {
                $this->line($current);
            } else {
                $this->info('A read-only token already exists (ends with …'.substr($current, -4).').');
                $this->line('Use --show to print it, or --rotate to replace it.');
            }

            return self::SUCCESS;
        }

        $token = bin2hex(random_bytes(32));

        $env = preg_replace('/^FINANCE_READ_TOKEN=.*(\R|$)/m', '', $env);
        $env = rtrim($env).PHP_EOL.'FINANCE_READ_TOKEN='.$token.PHP_EOL;
        file_put_contents($envPath, $env);

        $this->call('config:clear');
        $this->info('Read-only finance token saved to .env (ends with …'.substr($token, -4).').');
        $this->line('Run with --show to print it.');

        return self::SUCCESS;
    }
}
