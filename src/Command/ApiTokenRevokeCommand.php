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

use App\Entity\ApiToken;
use App\Repository\ApiTokenRepository;
use App\Security\ApiTokenManager;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'phyxo:api-token:revoke',
    description: 'Revokes a REST API token'
)]
class ApiTokenRevokeCommand extends Command
{
    public function __construct(
        private readonly ApiTokenRepository $apiTokenRepository,
        private readonly ApiTokenManager $apiTokenManager,
        private readonly string $rootProjectDir,
    ) {
        parent::__construct();
    }

    #[Override]
    public function isEnabled(): bool
    {
        return is_readable(sprintf('%s/.env.local', $this->rootProjectDir));
    }

    protected function configure(): void
    {
        $this->addArgument('id', InputArgument::REQUIRED, 'Id of the token, as shown by phyxo:api-token:list');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $id = $input->getArgument('id');
        $apiToken = is_string($id) && ctype_digit($id) ? $this->apiTokenRepository->find((int) $id) : null;
        if (!is_string($id) || !$apiToken instanceof ApiToken) {
            $io->error(sprintf('Token #%s does not exist.', is_string($id) ? $id : ''));

            return Command::FAILURE;
        }

        $this->apiTokenManager->revoke($apiToken);
        $io->success(sprintf('Token #%s "%s" of user "%s" has been revoked.', $id, $apiToken->getName(), $apiToken->getUser()->getUserIdentifier()));

        return Command::SUCCESS;
    }
}
