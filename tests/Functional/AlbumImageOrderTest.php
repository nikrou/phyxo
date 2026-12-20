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

use App\Entity\Album;
use App\Entity\Config;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AlbumImageOrderTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Album $album;

    /** @var array<string, Image> */
    private array $images = [];

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        // as in install/config.sql: the chosen order comes first, then this one
        $this->getEntityManager()->persist(new Config()->setParam('order_by')->setValue('[["date_available", "DESC"], ["file", "ASC"], ["id", "ASC"]]')->setType(ConfEnum::JSON));
        $this->getEntityManager()->flush();

        $this->album = $this->createAlbum('Fruits');
        // posted from the newest to the oldest: the default order (date posted) differs from the order by title
        foreach (['Banana' => '2026-01-03', 'Apple' => '2026-01-02', 'Cherry' => '2026-01-01'] as $name => $date) {
            $this->images[$name] = $this->createImage($name, [$this->album])->setDateAvailable(new DateTime($date));
        }

        $this->getEntityManager()->flush();

        $this->client->loginUser($this->createVisitor());
    }

    /**
     * @return iterable<string, array{int, list<string>}>
     */
    public static function titleOrders(): iterable
    {
        yield 'title, A to Z' => [1, ['Apple', 'Banana', 'Cherry']];
        yield 'title, Z to A' => [2, ['Cherry', 'Banana', 'Apple']];
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('titleOrders')]
    public function testImagesAreSortedByTitle(int $order, array $expected): void
    {
        $this->client->request('GET', sprintf('/album/%d?order=%d', $this->album->getId(), $order));

        $this->assertImages($expected);
    }

    public function testTheChosenOrderIsKeptUntilTheDefaultOneIsChosen(): void
    {
        $this->client->request('GET', sprintf('/album/%d?order=2', $this->album->getId()));
        $this->client->request('GET', sprintf('/album/%d', $this->album->getId()));
        $this->assertImages(['Cherry', 'Banana', 'Apple']);

        $this->client->request('GET', sprintf('/album/%d?order=0', $this->album->getId()));
        $this->assertImages(['Banana', 'Apple', 'Cherry']);
    }

    public function testAnOrderHiddenFromTheUserFallsBackToTheDefaultOne(): void
    {
        // by permissions: for administrators only
        $this->client->request('GET', sprintf('/album/%d?order=11', $this->album->getId()));
        $this->assertImages(['Banana', 'Apple', 'Cherry']);

        $this->client->request('GET', sprintf('/album/%d?order=99', $this->album->getId()));
        $this->assertImages(['Banana', 'Apple', 'Cherry']);
    }

    public function testEveryOrderOfTheMenuCanBeChosen(): void
    {
        $crawler = $this->client->request('GET', sprintf('/album/%d', $this->album->getId()));
        $urls = $crawler->filter('a[href*="order="]')->each(static fn ($link): string => (string) $link->attr('href'));
        $this->assertNotEmpty($urls);

        foreach (array_unique($urls) as $url) {
            $this->client->request('GET', $url);
            $this->assertResponseIsSuccessful($url);
        }
    }

    public function testUnknownAlbum(): void
    {
        $this->client->request('GET', '/album/999999');

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @param list<string> $expected
     */
    private function assertImages(array $expected): void
    {
        $this->assertResponseIsSuccessful();
        $ids = $this->client->getCrawler()->filter('img[data-photo-id]')->each(static fn ($img): int => (int) $img->attr('data-photo-id'));
        $this->assertSame(array_map(fn (string $name): ?int => $this->images[$name]->getId(), $expected), $ids);
    }

    private function createVisitor(): User
    {
        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];

        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();

        return UserFactory::new(['username' => 'john'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::NORMAL, 'level' => UserPrivacyLevelType::DEFAULT])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_NORMAL'))
            ->create();
    }
}
