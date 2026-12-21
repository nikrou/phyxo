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
use App\Enum\UserStatusType;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Translation\TranslatorBagInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ThemeTranslationTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    public function testAVisitorWithoutSessionGetsTheTranslationsOfTheDefaultTheme(): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->getEntityManager()->flush();
        UserFactory::new(['username' => 'guest'])
            ->withUserInfos(['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7, 'status' => UserStatusType::GUEST])
            ->create();

        $client->request('GET', '/');
        $this->assertResponseIsSuccessful();

        $translator = static::getContainer()->get('translator');
        $this->assertInstanceOf(TranslatorBagInterface::class, $translator);
        // "Grid view" is only in the catalogue of the theme
        $this->assertTrue($translator->getCatalogue('en_GB')->defines('Grid view'));
    }

    private function getEntityManager(): EntityManagerInterface
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get('doctrine.orm.entity_manager');

        return $entityManager;
    }
}
