<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class DeploymentCheck extends Command
{
    protected $signature = 'app:deployment-check {--production : Require production settings}';

    protected $description = 'Check deployment configuration, database schema, build assets, and private storage without modifying data';

    public function handle(): int
    {
        $failures = 0;
        $check = function (bool $passes, string $label) use (&$failures): void {
            if ($passes) {
                $this->info('PASS '.$label);
            } else {
                $failures++;
                $this->error('FAIL '.$label);
            }
        };

        $check(PHP_VERSION_ID >= 80300, 'PHP 8.3 or newer');
        $check((bool) config('app.key'), 'Application key configured');
        $check(is_file(public_path('build/manifest.json')), 'Production asset manifest exists');
        $check(! is_file(public_path('hot')), 'No development Vite hot file');
        foreach ([storage_path('framework/cache'), storage_path('framework/sessions'), storage_path('framework/views'), storage_path('logs'), base_path('bootstrap/cache')] as $directory) {
            $check(is_dir($directory) && is_writable($directory), 'Writable '.str_replace(base_path().'/', '', $directory));
        }

        $root = Storage::disk('local')->path('');
        $check(is_dir($root) && is_writable($root), 'Private upload storage is writable');
        $realRoot = realpath($root);
        $publicRoot = realpath(public_path());
        $check($realRoot !== false && $publicRoot !== false && $realRoot !== $publicRoot && ! str_starts_with($realRoot, $publicRoot.DIRECTORY_SEPARATOR), 'Local uploads are outside public web root');

        try {
            DB::connection()->getPdo();
            $check(true, 'Database connection');
            $migrator = app('migrator');
            $ran = $migrator->getRepository()->getRan();
            $files = $migrator->getMigrationFiles(database_path('migrations'));
            $check(array_diff(array_keys($files), $ran) === [], 'All application migrations applied');
            $check(Schema::hasTable('branches') && Schema::hasTable('register_sessions') && Schema::hasColumn('reseller_payments', 'proof_path'), 'Branch, register, and payment-proof schema exists');
            $invalidBranches = DB::table('users')->leftJoin('branches', 'branches.id', '=', 'users.branch_id')->whereNull('branches.id')->exists();
            $check(! $invalidBranches, 'Every account has a valid branch');
        } catch (\Throwable) {
            $check(false, 'Database/schema check could not complete; inspect server configuration');
        }

        if ($this->option('production')) {
            $check(app()->environment('production'), 'APP_ENV=production');
            $check(! config('app.debug'), 'APP_DEBUG=false');
            $check(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL uses HTTPS');
            $check((bool) config('session.secure'), 'Secure session cookies enabled');
        }

        $this->warn('Verify the web PHP/FPM upload limit is at least 5 MB and the request limit exceeds it; CLI settings may differ.');
        $this->warn('Back up both the database and storage/app/private, and verify restore on a separate environment.');
        $this->line($failures === 0 ? 'Checks passed. Complete the hosting smoke test before go-live.' : "{$failures} check(s) failed. Resolve them before deployment.");

        return $failures === 0 ? self::SUCCESS : self::FAILURE;
    }
}
