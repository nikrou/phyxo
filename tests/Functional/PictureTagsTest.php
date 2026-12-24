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

use App\Entity\Config;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PictureTagsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    #[DataProvider('pictureInfoLayouts')]
    public function testTheNameOfATagIsNotHtml(string $layout): void
    {
        $client = static::createClient();
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');
        // as in production: the templates of the picture page read variables that are not always defined
        $twig->disableStrictVariables();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->getEntityManager()->persist(
            new Config()->setParam('treflez')->setType(ConfEnum::JSON)->setValue(json_encode(['picture_info' => $layout], JSON_THROW_ON_ERROR))
        );
        $this->createUser('guest', UserStatusType::GUEST);
        $album = $this->createAlbum('Travels');
        $image = $this->createImage('Lake', [$album]);
        $this->createTag('<img src="x" id="injected">', [$image]);

        $crawler = $client->request('GET', sprintf('/picture/%d/album/%d', $image->getId(), $album->getId()));

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('#injected');
        $this->assertStringContainsString('<img src="x" id="injected">', $crawler->filter('#Tags')->text());
    }

    public function testTheNameOfATagIsNotHtmlInTheTitleOfItsPage(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST);
        $tag = $this->createTag('<img src="x" id="injected">', [$this->createImage('Lake', [$this->createAlbum('Travels')])]);

        $client->request('GET', '/tags/' . $tag->getId() . '-tag');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('#injected');
        $this->assertSelectorTextContains('.breadcrumb', '<img src="x" id="injected">');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function pictureInfoLayouts(): iterable
    {
        yield 'sidebar' => ['sidebar'];
        yield 'cards' => ['cards'];
        yield 'tabs' => ['tabs'];
    }
}
