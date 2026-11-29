<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the database: the tables (migrations), then the roles, users and one node per manifest
 * (seeders). Does nothing if the site is installed already. (Drupal: drush site:install.)
 *
 *   php artisan site:install           install, unless there are nodes already
 *   php artisan site:install --fresh   delete everything and install again
 */
final class InstallSite extends Command
{
    protected $signature = 'site:install {--fresh : Delete everything and install again}';

    protected $description = 'Create the tables, users and nodes';

    public function handle(): int
    {
        $this->createSqliteFile();
        // Files stored on the site (transcripts) are served from /storage.
        if (!is_link(public_path('storage')) && !file_exists(public_path('storage'))) {
            $this->call('storage:link');
        }

        if ($this->option('fresh')) {
            $this->call('migrate:fresh', ['--force' => true]);
        } elseif (Schema::hasTable('node') && DB::table('node')->exists()) {
            $this->info('Already installed. Use --fresh to start again.');

            return self::SUCCESS;
        } else {
            $this->call('migrate', ['--force' => true]);
        }
        $this->call('db:seed', ['--force' => true]);

        return self::SUCCESS;
    }

    /**
     * SQLite needs its file to exist before Laravel can connect.
     */
    private function createSqliteFile(): void
    {
        $path = (string) config('database.connections.sqlite.database');
        if (config('database.default') === 'sqlite' && $path !== ':memory:' && !is_file($path)) {
            if (!is_dir(dirname($path))) {
                mkdir(dirname($path), 0775, true);
            }
            touch($path);
        }
    }
}
