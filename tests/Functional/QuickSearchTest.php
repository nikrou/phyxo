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
use App\Entity\Search;
use App\Entity\Theme;
use App\Enum\UserPrivacyLevelType;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class QuickSearchTest extends WebTestCase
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
        $john = $this->createUser('john');
        $john->getUserInfos()->setTheme('treflez');
        $john->getUserInfos()->setLanguage('en_GB');

        $holidays = $this->createAlbum('Holidays');
        $this->createImage('Sunny Beach', [$holidays]);
        $this->createImage('Mountain', [$holidays]);
        $this->createImage('Secret beach', [$holidays], UserPrivacyLevelType::FAMILY);
        $this->getEntityManager()->flush();
        $this->client->loginUser($john);
    }

    #[DataProvider('searches')]
    public function testTheSearchBoxShowsThePhotosFound(string $words, int $photos): void
    {
        $this->client->request('GET', '/qsearch', ['q' => $words]);
        $this->assertResponseRedirects();
        $this->client->followRedirect();

        $this->assertResponseIsSuccessful();
        $this->assertCount($photos, $this->client->getCrawler()->filter('img[data-photo-id]'));
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function searches(): iterable
    {
        yield 'only the visible photo' => ['beach', 1];
        yield 'nothing found' => ['dog', 0];
    }

    public function testTheSameSearchIsSavedOnce(): void
    {
        $this->client->request('GET', '/qsearch', ['q' => 'beach']);
        $url = $this->client->getResponse()->headers->get('Location');
        $this->client->request('GET', '/qsearch', ['q' => 'beach']);

        $this->assertResponseRedirects((string) $url);
        $this->assertSame(1, $this->getEntityManager()->getRepository(Search::class)->count());
    }

    public function testAnEmptySearchIsNotFound(): void
    {
        $this->client->request('GET', '/qsearch', ['q' => '']);

        $this->assertResponseStatusCodeSame(404);
    }
}
