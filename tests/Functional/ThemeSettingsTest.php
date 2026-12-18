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
use App\Entity\User;
use App\Enum\UserStatusType;
use App\Repository\ConfigRepository;
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class ThemeSettingsTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();

        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $entityManager->flush();

        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];
        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();
        $admin = UserFactory::new(['username' => 'admin'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::WEBMASTER])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_WEBMASTER'))
            ->create();
        $this->client->loginUser($admin);
    }

    public function testSettingsPageDisplaysTheStoredSettings(): void
    {
        $this->client->request('GET', '/admin/theme/treflez');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('input[type="checkbox"][name="cat_nb_images"][checked]');
        $this->assertSelectorExists('select[name="picture_info"] option[value="cards"][selected]');
        $this->assertSelectorExists('input[type="hidden"][name="_token"]');
    }

    public function testSettingsAreSaved(): void
    {
        $crawler = $this->client->request('GET', '/admin/theme/treflez');
        $form = $crawler->selectButton('Save Settings')->form();
        $form['fluid_width']->tick();
        $form['cat_nb_images']->untick();
        $form['picture_info']->select('tabs');
        $form['logo_image_path']->setValue('');

        $this->client->submit($form);

        $this->assertResponseRedirects('/admin/theme/treflez');
        $values = $this->getStoredTreflezValues();
        $this->assertTrue($values['fluid_width']);
        $this->assertFalse($values['cat_nb_images']);
        $this->assertSame('tabs', $values['picture_info']);
        $this->assertSame('', $values['logo_image_path']);
    }

    public function testSettingsAreNotSavedWithoutCsrfToken(): void
    {
        $crawler = $this->client->request('GET', '/admin/theme/treflez');
        $values = $crawler->selectButton('Save Settings')->form()->getValues();
        $values['picture_info'] = 'tabs';
        $values['_token'] = 'invalid';

        $this->client->request('POST', '/admin/theme/treflez', $values);

        $this->assertResponseStatusCodeSame(422);
        $this->assertSelectorExists('select[name="picture_info"] option[value="tabs"][selected]');
        $this->assertNull($this->getConfigRepository()->findOneBy(['param' => 'theme_treflez']));
    }

    public function testInvalidChoiceIsRejected(): void
    {
        $crawler = $this->client->request('GET', '/admin/theme/treflez');
        $values = $crawler->selectButton('Save Settings')->form()->getValues();
        $values['picture_info'] = 'unknown-position';

        $this->client->request('POST', '/admin/theme/treflez', $values);

        $this->assertResponseStatusCodeSame(422);
        $this->assertNull($this->getConfigRepository()->findOneBy(['param' => 'theme_treflez']));
    }

    public function testUnknownThemeIsNotFound(): void
    {
        $this->client->request('GET', '/admin/theme/unknown');

        $this->assertResponseStatusCodeSame(404);
    }

    /**
     * @return array<string, mixed>
     */
    private function getStoredTreflezValues(): array
    {
        $config = $this->getConfigRepository()->findOneBy(['param' => 'theme_treflez']);
        $this->assertNotNull($config);
        $stored = json_decode((string) $config->getValue(), true, 512, JSON_THROW_ON_ERROR);
        $this->assertIsArray($stored);
        $this->assertIsArray($stored['values']);

        return $stored['values'];
    }

    private function getConfigRepository(): ConfigRepository
    {
        /** @var EntityManagerInterface $entityManager */
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $entityManager->clear();

        /** @var ConfigRepository $repository */
        $repository = $entityManager->getRepository(Config::class);

        return $repository;
    }
}
