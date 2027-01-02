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

namespace App\Tests\Command;

use App\Command\ApiTokenCreateCommand;
use App\Command\ApiTokenListCommand;
use App\Command\ApiTokenRevokeCommand;
use App\Entity\ApiToken;
use App\Enum\ApiTokenScope;
use App\Enum\UserStatusType;
use App\Repository\ApiTokenRepository;
use App\Security\ApiTokenManager;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Zenstruck\Console\Test\InteractsWithConsole;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ApiTokenCommandTest extends KernelTestCase
{
    use ResetDatabase;
    use Factories;
    use InteractsWithConsole;

    public function testCanCreateListAndRevokeToken(): void
    {
        UserFactory::new(['username' => 'john'])->withUserInfos(['status' => UserStatusType::NORMAL])->create();

        $output = $this->consoleCommand(ApiTokenCreateCommand::class)
            ->addArgument('john')
            ->addOption('name', 'backup')
            ->addOption('expires', '+30 days')
            ->execute()
            ->assertSuccessful()
            ->assertOutputContains('"backup" for user "john", expiring on')
            ->output();

        if (preg_match('/^(phyxo_[0-9a-f]{64})$/m', $output, $matches) !== 1) {
            $this->fail('The command prints the token.');
        }

        /** @var ApiTokenManager $apiTokenManager */
        $apiTokenManager = static::getContainer()->get(ApiTokenManager::class);
        $apiToken = $apiTokenManager->findValidToken($matches[1]);
        $this->assertInstanceOf(ApiToken::class, $apiToken);

        $this->consoleCommand(ApiTokenListCommand::class)
            ->addArgument('john')
            ->execute()
            ->assertSuccessful()
            ->assertOutputContains('backup');

        $this->consoleCommand(ApiTokenRevokeCommand::class)
            ->addArgument((string) $apiToken->getId())
            ->execute()
            ->assertSuccessful();

        /** @var ApiTokenRepository $apiTokenRepository */
        $apiTokenRepository = static::getContainer()->get(ApiTokenRepository::class);
        $this->assertSame([], $apiTokenRepository->findAll());
    }

    public function testTokenCanOnlyReadByDefault(): void
    {
        UserFactory::new(['username' => 'john'])->withUserInfos(['status' => UserStatusType::NORMAL])->create();

        $this->consoleCommand(ApiTokenCreateCommand::class)->addArgument('john')->execute()->assertSuccessful();

        $this->assertSame([ApiTokenScope::READ], $this->getOnlyToken()->getScopes());
    }

    public function testScopesAreChosenAtCreation(): void
    {
        UserFactory::new(['username' => 'john'])->withUserInfos(['status' => UserStatusType::NORMAL])->create();

        $this->consoleCommand('phyxo:api-token:create john --scope=admin --scope=write')->execute()->assertSuccessful();

        $this->assertSame([ApiTokenScope::WRITE, ApiTokenScope::ADMIN], $this->getOnlyToken()->getScopes());
        $this->consoleCommand(ApiTokenListCommand::class)->execute()->assertSuccessful()->assertOutputContains('write, admin');
    }

    #[TestWith(['delete', 'Unknown scope "delete".'])]
    #[TestWith(['admin', 'The scope "admin" also needs the scope "read" or "write".'])]
    public function testScopesAreValidated(string $scope, string $error): void
    {
        UserFactory::new(['username' => 'john'])->withUserInfos(['status' => UserStatusType::NORMAL])->create();

        $this->consoleCommand(sprintf('phyxo:api-token:create john --scope=%s', $scope))
            ->execute()
            ->assertStatusCode(Command::INVALID)
            ->assertOutputContains($error);
    }

    public function testUnknownUser(): void
    {
        $this->consoleCommand(ApiTokenCreateCommand::class)
            ->addArgument('nobody')
            ->execute()
            ->assertStatusCode(Command::FAILURE)
            ->assertOutputContains('User "nobody" does not exist.');
    }

    public function testExpirationMustBeInTheFuture(): void
    {
        UserFactory::new(['username' => 'john'])->withUserInfos(['status' => UserStatusType::NORMAL])->create();

        $this->consoleCommand(ApiTokenCreateCommand::class)
            ->addArgument('john')
            ->addOption('expires', '-1 day')
            ->execute()
            ->assertStatusCode(Command::INVALID)
            ->assertOutputContains('The expiration must be in the future.');
    }

    public function testGuestCannotGetAToken(): void
    {
        UserFactory::new(['username' => 'guest'])->withUserInfos(['status' => UserStatusType::GUEST])->create();

        $this->consoleCommand(ApiTokenCreateCommand::class)
            ->addArgument('guest')
            ->execute()
            ->assertStatusCode(Command::INVALID);
    }

    private function getOnlyToken(): ApiToken
    {
        /** @var ApiTokenRepository $apiTokenRepository */
        $apiTokenRepository = static::getContainer()->get(ApiTokenRepository::class);
        $apiTokens = $apiTokenRepository->findAll();
        $this->assertCount(1, $apiTokens);

        return $apiTokens[0];
    }
}
