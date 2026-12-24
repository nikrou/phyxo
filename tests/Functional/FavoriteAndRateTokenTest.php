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

use App\Entity\Favorite;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Rate;
use App\Entity\Theme;
use App\Entity\User;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * A user who follows a link or opens a page of another site must not change favorites or rates.
 */
class FavoriteAndRateTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private User $john;
    private Image $lake;
    private Image $beach;
    private string $lakeUrl;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->john = $this->createUser('john');
        $this->john->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        $album = $this->createAlbum('Travels');
        $this->lake = $this->createImage('Lake', [$album]);
        $this->beach = $this->createImage('Beach', [$album]);
        $this->lakeUrl = sprintf('/picture/%d/album/%d', $this->lake->getId(), $album->getId());
        $this->client->loginUser($this->john);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function favoriteActions(): iterable
    {
        yield 'add' => ['/add-to-favorites/BEACH'];
        yield 'remove' => ['/remove-from-favorites/LAKE'];
        yield 'remove all' => ['/remove-all-favorites'];
    }

    #[DataProvider('favoriteActions')]
    public function testALinkDoesNotChangeTheFavorites(string $url): void
    {
        $this->addFavorite($this->lake);

        $this->client->request('GET', $this->replaceIds($url));

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertSame([$this->lake->getId()], $this->favoriteIds());
    }

    #[DataProvider('favoriteActions')]
    public function testAFormOfAnotherSiteDoesNotChangeTheFavorites(string $url): void
    {
        $this->addFavorite($this->lake);

        $this->client->request('POST', $this->replaceIds($url), ['_token' => 'forged']);

        $this->assertResponseRedirects('/favorites');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame([$this->lake->getId()], $this->favoriteIds());
    }

    public function testAPhotoIsAddedThenRemovedFromItsPage(): void
    {
        $this->submit($this->lakeUrl, 'button[title="Add this photo to your favorites"]');
        $this->assertResponseRedirects('/favorites');
        $this->assertSame([$this->lake->getId()], $this->favoriteIds());

        $this->submit($this->lakeUrl, 'button[title="Delete this photo from your favorites"]');
        $this->assertResponseRedirects('/favorites');
        $this->assertSame([], $this->favoriteIds());
    }

    public function testAllTheFavoritesAreRemoved(): void
    {
        $this->addFavorite($this->lake);
        $this->addFavorite($this->beach);

        $this->submit('/favorites', 'button[title="Delete all photos from your favorites"]');

        $this->assertResponseRedirects('/favorites');
        $this->assertSame([], $this->favoriteIds());
    }

    public function testTheScriptOfThePhotoPageGetsTheUrlOfTheOppositeAction(): void
    {
        $crawler = $this->client->request('GET', $this->lakeUrl);
        $form = $crawler->filter('button[title="Add this photo to your favorites"]')->form();

        $this->client->xmlHttpRequest('POST', $form->getUri(), $form->getPhpValues());

        $this->assertResponseIsSuccessful();
        $response = json_decode((string) $this->client->getResponse()->getContent(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('/remove-from-favorites/' . $this->lake->getId(), $response['href']);

        $this->client->xmlHttpRequest('POST', $response['href'], $form->getPhpValues());

        $this->assertResponseIsSuccessful();
        $this->assertSame([], $this->favoriteIds());
    }

    public function testTheScriptOfThePhotoPageIsToldThatTheTokenIsInvalid(): void
    {
        $this->client->xmlHttpRequest('POST', '/add-to-favorites/' . $this->lake->getId(), ['_token' => 'expired']);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertStringContainsString('Invalid security token', (string) $this->client->getResponse()->getContent());
        $this->assertSame([], $this->favoriteIds());
    }

    public function testAFormOfAnotherSiteDoesNotRate(): void
    {
        [, , , $section, $albumId] = explode('/', $this->lakeUrl);
        $this->client->request('POST', '/rate', ['rating' => '5', 'image_id' => (string) $this->lake->getId(), 'section' => $section, 'element_id' => $albumId, '_token' => 'forged']);

        $this->assertResponseRedirects($this->lakeUrl);
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame(0, $this->getEntityManager()->getRepository(Rate::class)->count([]));
    }

    public function testAPhotoIsRatedFromItsPage(): void
    {
        $this->submit($this->lakeUrl, 'input[name="rate-picture"]', ['rating' => '5']);

        $this->assertResponseRedirects($this->lakeUrl);
        $this->assertSame(1, $this->getEntityManager()->getRepository(Rate::class)->count([]));
    }

    /**
     * @param array<string, string> $values
     */
    private function submit(string $page, string $buttonSelector, array $values = []): void
    {
        $crawler = $this->client->request('GET', $page);
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter($buttonSelector)->form(), $values);
    }

    private function replaceIds(string $url): string
    {
        return strtr($url, ['LAKE' => (string) $this->lake->getId(), 'BEACH' => (string) $this->beach->getId()]);
    }

    private function addFavorite(Image $image): void
    {
        $favorite = new Favorite();
        $favorite->setUser($this->john);
        $favorite->setImage($image);
        $this->getEntityManager()->persist($favorite);
        $this->getEntityManager()->flush();
    }

    /**
     * @return list<int|null>
     */
    private function favoriteIds(): array
    {
        return array_map(
            static fn (Favorite $favorite): ?int => $favorite->getImage()->getId(),
            $this->getEntityManager()->getRepository(Favorite::class)->findAll()
        );
    }
}
