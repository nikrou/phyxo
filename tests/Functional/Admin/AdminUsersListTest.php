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

namespace App\Tests\Functional\Admin;

use App\Entity\Group;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminUsersListTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $this->getEntityManager()->flush();
    }

    /**
     * @param list<string> $statuses
     */
    #[TestWith([UserStatusType::WEBMASTER, ['admin', 'normal', 'guest']])]
    #[TestWith([UserStatusType::ADMIN, ['normal', 'guest']])]
    public function testOffersOnlyTheStatusesTheUserCanGive(UserStatusType $status, array $statuses): void
    {
        $crawler = $this->requestList($status);

        $this->assertEqualsCanonicalizing($statuses, $this->optionValues($crawler->filter('[data-action-field="status"] option')));
        $this->assertContains('webmaster', $this->optionValues($crawler->filter('#users-filters [name="status"] option')));
    }

    public function testHidesTheActionsOnGroupsWithoutAnyGroup(): void
    {
        $crawler = $this->requestList(UserStatusType::WEBMASTER);

        $this->assertCount(0, $crawler->filter('#users-filters [name="group"], [data-bulk-action^="group_"]'));
    }

    public function testFiltersByGroupAndEscapesTheNamesInTheScript(): void
    {
        $this->getEntityManager()->persist(new Group()->setName('</script><b>Family'));

        $crawler = $this->requestList(UserStatusType::WEBMASTER);

        $this->assertSame(['All groups', '</script><b>Family'], $crawler->filter('#users-filters [name="group"] option')->each(static fn (Crawler $option): string => $option->text()));
        $this->assertCount(2, $crawler->filter('[data-bulk-action^="group_"]'));
        $this->assertStringNotContainsString('</script><b>Family', (string) $this->client->getResponse()->getContent());
    }

    public function testEveryActionHasItsField(): void
    {
        $this->getEntityManager()->persist(new Group()->setName('Family'));

        $crawler = $this->requestList(UserStatusType::WEBMASTER);

        $actions = $crawler->filter('[data-bulk-action]')->each(static fn (Crawler $button): string => (string) $button->attr('data-bulk-action'));
        $fields = $crawler->filter('[data-action-field]')->each(static fn (Crawler $field): string => (string) $field->attr('data-action-field'));
        $this->assertNotEmpty($actions);
        $this->assertSame([], array_diff($actions, $fields));
    }

    public function testThePageOfAUserLinksToTheirPermissions(): void
    {
        $this->requestList(UserStatusType::WEBMASTER);
        $visitor = $this->createUser('visitor', UserStatusType::NORMAL);
        $visitor->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();

        $crawler = $this->client->request('GET', '/admin/users/' . $visitor->getId() . '/edit');

        $this->assertResponseIsSuccessful();
        $this->assertCount(1, $crawler->filter('.nav-tabs a[href="/admin/users/' . $visitor->getId() . '/perm"]'));
    }

    public function testThePagesOfAUserKeepTheMenuOfTheUsersOpen(): void
    {
        $this->requestList(UserStatusType::WEBMASTER);
        $visitor = $this->createUser('visitor', UserStatusType::NORMAL);
        $visitor->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();

        foreach (['/admin/users/add', '/admin/users/' . $visitor->getId() . '/edit', '/admin/users/' . $visitor->getId() . '/perm'] as $page) {
            $this->client->request('GET', $page);

            $this->assertResponseIsSuccessful();
            $this->assertStringContainsString("var menuitem_active = '/admin/users'", (string) $this->client->getResponse()->getContent(), $page);
        }
    }

    private function requestList(UserStatusType $status): Crawler
    {
        $user = $this->createUser('manager', $status);
        $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $this->client->loginUser($user);

        $crawler = $this->client->request('GET', '/admin/users');
        $this->assertResponseIsSuccessful();

        return $crawler;
    }

    /**
     * @return list<string>
     */
    private function optionValues(Crawler $options): array
    {
        return $options->each(static fn (Crawler $option): string => (string) $option->attr('value'));
    }
}
