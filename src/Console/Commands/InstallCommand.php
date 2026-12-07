<?php

declare(strict_types=1);

namespace Julitom3\Cubes\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class InstallCommand extends Command
{
    /**
     * The command signature.
     */
    protected $signature = 'cubes:install
        {--force : Overwrite files that were already published}
        {--store : Install the reports store without asking}';

    /**
     * The command description.
     */
    protected $description = 'Publish the Cubes configuration and translations, and optionally install the reports store';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        foreach (['cubes-config', 'cubes-lang'] as $tag) {
            $this->publish($tag, (bool) $this->option('force'));
        }

        if ($this->option('store') || $this->confirm((string) trans('cubes::messages.commands.store_question'), false)) {
            $this->installStore();
        }

        $this->components->info((string) trans('cubes::messages.commands.installed'));
        $this->line((string) trans('cubes::messages.commands.next_steps'));

        return self::SUCCESS;
    }

    /**
     * Publish the migration of the saved reports table and run it. Laravel renames a published
     * migration to the current time, so it is only published when it is not there yet.
     */
    private function installStore(): void
    {
        if (File::glob(database_path('migrations/*_create_cubes_reports_table.php')) === []) {
            $this->publish('cubes-migrations', false);
        }

        $this->call('migrate');

        $this->components->info((string) trans('cubes::messages.commands.store_installed'));
    }

    private function publish(string $tag, bool $force): void
    {
        $this->callSilently('vendor:publish', [
            '--tag' => $tag,
            '--force' => $force,
        ]);

        $this->components->twoColumnDetail($tag, (string) trans('cubes::messages.commands.published'));
    }
}
