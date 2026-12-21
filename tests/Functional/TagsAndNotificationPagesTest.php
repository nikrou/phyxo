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

namespace App\Tests\Functional;

use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Entity\UserFeed;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TagsAndNotificationPagesTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $john;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();

        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();
        $this->john = UserFactory::new(['username' => 'john'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::NORMAL, 'level' => UserPrivacyLevelType::DEFAULT])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_NORMAL'))
            ->create();

        $this->client->loginUser($this->john);
    }

    public function testTagsPageWithoutTags(): void
    {
        foreach (['/tags', '/tags/cloud', '/tags/letters'] as $url) {
            $this->client->request('GET', $url);

            $this->assertResponseIsSuccessful($url);
        }
    }

    public function testTagsPageUsesTheDisplayModeOfTheUrl(): void
    {
        $holidays = $this->createAlbum('Holidays');
        $this->createTag('Beach', [$this->createImage('Sunset', [$holidays])]);

        $this->client->request('GET', '/tags/letters');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#tagLetters, .tag-letters, [id^="letter"]');

        $this->client->request('GET', '/tags/cloud');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('#tagCloud, #tagCloudCanvas');
    }

    public function testNotificationPageCreatesTheFeedOfTheUser(): void
    {
        $this->client->request('GET', '/notification');

        $this->assertResponseIsSuccessful();
        $feed = $this->getEntityManager()->getRepository(UserFeed::class)->findOneBy(['user' => $this->john->getId()]);
        $this->assertNotNull($feed);
        $this->assertSelectorExists(sprintf('a[href$="/feed/%s"]', $feed->getUuid()));
    }

    public function testEachUserGetsAFeed(): void
    {
        $mary = UserFactory::new(['username' => 'mary'])
            ->withUserInfos(['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7, 'status' => UserStatusType::NORMAL])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_NORMAL'))
            ->create();

        $this->client->request('GET', '/notification');
        $this->assertResponseIsSuccessful();
        $this->client->loginUser($mary);
        $this->client->request('GET', '/notification');
        $this->assertResponseIsSuccessful();

        $feeds = $this->getEntityManager()->getRepository(UserFeed::class)->findAll();
        $this->assertCount(2, $feeds);
        $this->assertNotSame($feeds[0]->getUuid(), $feeds[1]->getUuid());
    }

    public function testRegeneratingTheFeedUrlInvalidatesTheOldOne(): void
    {
        $crawler = $this->client->request('GET', '/notification');
        $oldUuid = $this->feedUuid($this->john);

        $this->client->submit($crawler->selectButton('Change the URL of the feeds')->form());
        $this->assertResponseRedirects('/notification');
        $this->client->followRedirect();

        $newUuid = $this->feedUuid($this->john);
        $this->assertNotSame($oldUuid, $newUuid);
        $this->assertSelectorExists(sprintf('a[href$="/feed/%s"]', $newUuid));

        $this->client->request('GET', '/feed/' . $oldUuid);
        $this->assertResponseStatusCodeSame(404);
    }

    public function testTheGuestCannotChangeTheUrlOfTheSharedGuestFeed(): void
    {
        $this->client->request('GET', '/logout');
        $this->client->request('GET', '/notification');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('form[action$="/notification/regenerate"]');
    }

    private function feedUuid(User $user): string
    {
        $this->getEntityManager()->clear();
        $feed = $this->getEntityManager()->getRepository(UserFeed::class)->findOneBy(['user' => $user->getId()]);
        $this->assertNotNull($feed);

        return $feed->getUuid();
    }
}
