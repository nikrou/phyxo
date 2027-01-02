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

use App\Entity\User;
use App\Enum\ApiTokenScope;
use App\Enum\UserStatusType;
use App\Repository\UserRepository;
use App\Security\ApiTokenManager;
use DateMalformedStringException;
use Override;
use Psr\Clock\ClockInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'phyxo:api-token:create',
    description: 'Creates a personal token to authenticate against the REST API'
)]
class ApiTokenCreateCommand extends Command
{
    public function __construct(
        private readonly UserRepository $userRepository,
        private readonly ApiTokenManager $apiTokenManager,
        private readonly ClockInterface $clock,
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
        $this
            ->addArgument('username', InputArgument::REQUIRED, 'Owner of the token')
            ->addOption('name', null, InputOption::VALUE_REQUIRED, 'Label to recognize the token', 'cli')
            ->addOption('expires', null, InputOption::VALUE_REQUIRED, 'Expiration, as a date or relative to now (e.g. "+90 days"); never expires when omitted')
            ->addOption('scope', null, InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'What the token can do: read, write or admin (operations under /api/admin, with read or write); repeat the option for several scopes', [ApiTokenScope::READ->value])
            ->setHelp(<<<'HELP'
The <info>%command.name%</info> command creates an API token for a user and prints it once:

  <info>php %command.full_name% john --name="backup script" --expires="+90 days"</info>

The token can only read, unless other scopes are given:

  <info>php %command.full_name% john --scope=read --scope=write --scope=admin</info>

Send it in the Authorization header of REST API calls:

  <info>curl -H "Authorization: Bearer phyxo_..." https://example.com/api/me</info>
HELP);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $username = $input->getArgument('username');
        if (!is_string($username)) {
            return Command::INVALID;
        }

        $user = $this->userRepository->findOneBy(['username' => $username]);
        if (!$user instanceof User) {
            $io->error(sprintf('User "%s" does not exist.', $username));

            return Command::FAILURE;
        }

        if ($user->getUserInfos()->getStatus() === UserStatusType::GUEST) {
            $io->error('Tokens cannot be created for the guest user.');

            return Command::INVALID;
        }

        $name = $input->getOption('name');
        $name = is_string($name) ? trim($name) : '';
        if ($name === '' || mb_strlen($name) > 100) {
            $io->error('The token name must contain between 1 and 100 characters.');

            return Command::INVALID;
        }

        $expiresAt = null;
        $expires = $input->getOption('expires');
        if (is_string($expires) && $expires !== '') {
            try {
                $expiresAt = $this->clock->now()->modify($expires);
            } catch (DateMalformedStringException) {
                $io->error(sprintf('Invalid expiration "%s".', $expires));

                return Command::INVALID;
            }

            if ($expiresAt <= $this->clock->now()) {
                $io->error('The expiration must be in the future.');

                return Command::INVALID;
            }
        }

        $scopes = [];
        foreach ((array) $input->getOption('scope') as $value) {
            $scope = is_string($value) ? ApiTokenScope::tryFrom($value) : null;
            if ($scope === null) {
                $io->error(sprintf('Unknown scope "%s". Available scopes: %s.', is_string($value) ? $value : '', implode(', ', ApiTokenScope::values())));

                return Command::INVALID;
            }

            $scopes[] = $scope;
        }

        if (!ApiTokenScope::allowAnyRequest($scopes)) {
            $io->error('The scope "admin" also needs the scope "read" or "write".');

            return Command::INVALID;
        }

        [$apiToken, $plainToken] = $this->apiTokenManager->create($user, $name, $expiresAt, $scopes);

        $io->success(sprintf(
            'Created token #%d "%s" for user "%s"%s.',
            (int) $apiToken->getId(),
            $name,
            $username,
            $expiresAt !== null ? sprintf(', expiring on %s', $expiresAt->format('Y-m-d H:i:s')) : ''
        ));
        $io->writeln('Copy it now, it will not be shown again:');
        $io->writeln($plainToken);

        return Command::SUCCESS;
    }
}
