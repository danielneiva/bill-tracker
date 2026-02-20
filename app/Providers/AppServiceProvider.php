<?php

namespace App\Providers;

use App\Services\BillService;
use App\Services\GmailService;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // When running as a standalone PHAR, the base path is inside the
        // read-only archive. Redirect all writable paths to ~/.bill-tracker/
        // so the database is always writable.
        if (\Phar::running()) {
            $home = $_SERVER['HOME'] ?? getenv('HOME') ?? sys_get_temp_dir();
            $dataDir = $home . DIRECTORY_SEPARATOR . '.bill-tracker';

            if (!is_dir($dataDir)) {
                mkdir($dataDir, 0755, true);
            }

            config([
                'database.connections.sqlite.database' => $dataDir . DIRECTORY_SEPARATOR . 'database.sqlite',
            ]);
        }
    }

    public function register(): void
    {
        $this->app->register(\Webklex\IMAP\Providers\LaravelServiceProvider::class);

        $this->app->singleton(GmailService::class , fn() => new GmailService());

        $this->app->bind(BillService::class , fn() => new BillService());
    }
}