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
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class PictureAlbumsTest extends WebTestCase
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
    }

    public function testPrivateAlbumsAreNamedOnlyToTheirUsers(): void
    {
        $mary = $this->createVisitor('mary');
        $john = $this->createVisitor('john');
        $travels = $this->createAlbum('Travels');
        $wedding = $this->createAlbum('Wedding', null, Album::STATUS_PRIVATE);
        $wedding->addUserAccess($mary);
        $url = sprintf('/picture/%d/album/%d', $this->createImage('Lake', [$wedding, $travels])->getId(), $travels->getId());
        $this->getEntityManager()->flush();

        $this->client->loginUser($john);
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#Categories', 'Travels');
        $this->assertStringNotContainsString('Wedding', (string) $this->client->getResponse()->getContent());

        $this->client->loginUser($mary);
        $this->client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#Categories', 'Wedding');
    }

    private function createVisitor(string $name): User
    {
        $user = $this->createUser($name);
        $user->getUserInfos()->setTheme('treflez');
        $user->getUserInfos()->setLanguage('en_GB');

        return $user;
    }
}
