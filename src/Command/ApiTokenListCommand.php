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
use App\Entity\User;
use App\Enum\ApiTokenScope;
use App\Repository\ApiTokenRepository;
use App\Repository\UserRepository;
use Override;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'phyxo:api-token:list',
    description: 'Shows the REST API tokens, for all users or for one of them'
)]
class ApiTokenListCommand extends Command
{
    public function __construct(
        private readonly ApiTokenRepository $apiTokenRepository,
        private readonly UserRepository $userRepository,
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
        $this->addArgument('username', InputArgument::OPTIONAL, 'Only show the tokens of this user');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $username = $input->getArgument('username');
        if (is_string($username)) {
            $user = $this->userRepository->findOneBy(['username' => $username]);
            if (!$user instanceof User) {
                $io->error(sprintf('User "%s" does not exist.', $username));

                return Command::FAILURE;
            }
            $apiTokens = $this->apiTokenRepository->findByUser($user);
        } else {
            $apiTokens = $this->apiTokenRepository->findBy([], ['id' => 'ASC']);
        }

        $io->table(
            ['Id', 'User', 'Name', 'Scopes', 'Created at', 'Expires at', 'Last used at'],
            array_map(static fn (ApiToken $apiToken): array => [
                $apiToken->getId(),
                $apiToken->getUser()->getUserIdentifier(),
                $apiToken->getName(),
                implode(', ', array_map(static fn (ApiTokenScope $scope): string => $scope->value, $apiToken->getScopes())),
                $apiToken->getCreatedAt()->format('Y-m-d H:i:s'),
                $apiToken->getExpiresAt()?->format('Y-m-d H:i:s') ?? 'never',
                $apiToken->getLastUsedAt()?->format('Y-m-d H:i:s') ?? 'never',
            ], $apiTokens)
        );

        return Command::SUCCESS;
    }
}
