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
use App\Enum\UserStatusType;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The block "Links" of the menubar: the links of $conf['links'].
 */
class MenubarLinksTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    public function testTheLinksOfTheConfigurationAreDisplayedInTheMenu(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $links = [
            'https://example.org/' => 'Example',
            'https://example.org/new' => ['label' => 'New window', 'new_window' => true],
            '/about' => ['label' => 'Same window', 'new_window' => false],
        ];
        $config = $this->getEntityManager()->find(Config::class, 'links');
        $this->assertInstanceOf(Config::class, $config);
        $config->setValue(json_encode($links, JSON_THROW_ON_ERROR));
        $this->createUser('guest', UserStatusType::GUEST);

        $crawler = $client->request('GET', '/about');

        $this->assertResponseIsSuccessful();
        $this->assertSame(
            [
                ['Example', 'https://example.org/', '_blank', 'noopener'],
                ['New window', 'https://example.org/new', '_blank', 'noopener'],
                ['Same window', '/about', null, null],
            ],
            $crawler->filterXPath('//li[button[normalize-space() = "Links"]]//a')
                ->each(static fn ($link): array => [$link->text(), $link->attr('href'), $link->attr('target'), $link->attr('rel')])
        );
    }
}
