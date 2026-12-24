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

use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class TagImagesPageTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Image $beach;
    private Tag $sea;
    private Tag $sun;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();

        $holidays = $this->createAlbum('Holidays');
        $this->beach = $this->createImage('Beach', [$holidays]);
        $harbour = $this->createImage('Harbour', [$holidays]);
        $this->sea = $this->createTag('Sea', [$this->beach, $harbour]);
        $this->sun = $this->createTag('Sun', [$this->beach]);

        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();
        $john = UserFactory::new(['username' => 'john'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::NORMAL, 'level' => UserPrivacyLevelType::DEFAULT])
            ->afterInstantiate(static fn ($user) => $user->addRole('ROLE_NORMAL'))
            ->create();
        $this->client->loginUser($john);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function urlsWithOrWithoutNames(): iterable
    {
        yield 'with the names of the tags' => [true];
        yield 'with their ids only' => [false];
    }

    #[DataProvider('urlsWithOrWithoutNames')]
    public function testImagesCarryingEveryTag(bool $withNames): void
    {
        $segments = array_map(
            static fn (Tag $tag): string => $withNames ? $tag->getId() . '-' . $tag->getUrlName() : (string) $tag->getId(),
            [$this->sea, $this->sun]
        );

        $this->client->request('GET', '/tags/' . implode('/', $segments));

        $this->assertResponseIsSuccessful();
        $ids = $this->client->getCrawler()->filter('img[data-photo-id]')->each(static fn ($img): int => (int) $img->attr('data-photo-id'));
        $this->assertSame([$this->beach->getId()], $ids);
    }

    public function testTheNameOfATagIsEscapedInTheTitle(): void
    {
        $tag = $this->createTag('<script>alert(1)</script>', [$this->beach]);

        $this->client->request('GET', '/tags/' . $tag->getId());

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('.breadcrumb', '<script>alert(1)</script>');
        $this->assertStringNotContainsString('<script>alert(1)</script>', (string) $this->client->getResponse()->getContent());
    }

    public function testUnknownTag(): void
    {
        $this->client->request('GET', '/tags/not-a-tag');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $this->client->getCrawler()->filter('img[data-photo-id]'));
    }
}
