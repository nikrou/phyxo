<?php
/*
 * This file is part of Phyxo package
 *
 * Copyright(c) Nicolas Roudaire  https://www.phyxo.net/
 * Licensed under the GPL version 2.0 license.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace App\Command;

use App\Doctrine\Migrations\DatabaseMigrator;
use App\Services\ThemeManager;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'phyxo:upgrade',
    description: 'Upgrades the database schema to the installed release'
)]
class UpgradeCommand extends Command
{
    private string $localEnvFile = '';

    public function __construct(private readonly DatabaseMigrator $databaseMigrator, private readonly ThemeManager $themeManager, private readonly string $rootProjectDir)
    {
        parent::__construct();
        $this->localEnvFile = sprintf('%s/.env.local', $this->rootProjectDir);
    }

    #[Override]
    public function isEnabled(): bool
    {
        return is_readable($this->localEnvFile);
    }

    protected function configure(): void
    {
        $this->setHelp(<<<'HELP'
            The <info>%command.name%</info> command applies the database migrations not applied yet,
            then publishes the assets of the active themes in public/themes.

            An installation of Phyxo 5.0 is upgraded too: its schema is recognized as the initial one.
            Older releases must be upgraded to Phyxo 5.0 first.
            HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $applied = $this->databaseMigrator->migrate();
        if ($applied === []) {
            $io->success('The database is already up to date.');
        } else {
            $io->listing($applied);
            $io->success(sprintf('%d migration(s) applied.', count($applied)));
        }

        $this->themeManager->publishAssets();

        return Command::SUCCESS;
    }
}
