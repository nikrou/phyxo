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

use App\Entity\History;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\ConfEnum;
use App\Enum\UserStatusType;
use PHPUnit\Framework\Attributes\TestWith;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class HistoryTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    #[TestWith([UserStatusType::GUEST, 'history_guest'])]
    #[TestWith([UserStatusType::NORMAL, 'log'])]
    #[TestWith([UserStatusType::ADMIN, 'history_admin'])]
    #[TestWith([UserStatusType::WEBMASTER, 'history_admin'])]
    public function testTheVisitsOfEachKindOfUserHaveTheirSetting(UserStatusType $status, string $setting): void
    {
        $client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $this->createUser('guest', UserStatusType::GUEST)->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        if ($status !== UserStatusType::GUEST) {
            $user = $this->createUser('john', $status);
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $album = $this->createAlbum('Travels');
        $image = $this->createImage('Lake', [$album]);
        $image->setPath('./tests/fixtures/media/img2.jpg');
        $this->getEntityManager()->flush();
        if (isset($user)) {
            $client->loginUser($user);
        }

        $url = sprintf('/picture/%d/album/%d', $image->getId(), $album->getId());
        foreach (['history_guest', 'log', 'history_admin'] as $param) {
            $this->changeSetting($param, $param !== $setting);
        }

        $client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSame(0, $this->getEntityManager()->getRepository(History::class)->count());

        foreach (['history_guest', 'log', 'history_admin'] as $param) {
            $this->changeSetting($param, $param === $setting);
        }

        $client->request('GET', $url);
        $this->assertResponseIsSuccessful();
        $this->assertSame(1, $this->getEntityManager()->getRepository(History::class)->count());
    }

    private function changeSetting(string $name, bool $value): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam($name, $value, ConfEnum::BOOLEAN);
    }
}
