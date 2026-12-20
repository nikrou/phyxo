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
use App\Tests\Factory\UserFactory;
use Doctrine\ORM\EntityManagerInterface;
use DOMElement;
use Override;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class MaintenancePageTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;

    private KernelBrowser $client;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();

        $entityManager = $this->getEntityManager();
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

    public function testTheGalleryIsLockedThenUnlocked(): void
    {
        $crawler = $this->client->request('GET', '/admin/maintenance');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('.gallery-locked');

        $this->client->submit($crawler->selectButton('Lock gallery')->form());
        $this->assertResponseRedirects('/admin/maintenance');
        $this->assertSame('true', $this->findConfigValue('gallery_locked'));

        $crawler = $this->client->followRedirect();
        $this->assertSelectorTextContains('.gallery-locked', 'The gallery is locked: only administrators can see it.');
        // the maintenance page has its own button to unlock the gallery
        $this->assertSelectorNotExists('.gallery-locked a');
        $this->assertCount(0, $crawler->selectButton('Lock gallery'));
        $this->client->submit($crawler->selectButton('Unlock gallery')->form());
        $this->assertResponseRedirects('/admin/maintenance');
        $this->assertSame('false', $this->findConfigValue('gallery_locked'));

        $this->client->followRedirect();
        $this->assertSelectorNotExists('.gallery-locked');
    }

    public function testTheOtherAdminPagesLinkToTheMaintenancePageWhileTheGalleryIsLocked(): void
    {
        $crawler = $this->client->request('GET', '/admin/maintenance');
        $this->client->submit($crawler->selectButton('Lock gallery')->form());

        $this->client->request('GET', '/admin/plugins');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorExists('.gallery-locked a[href="/admin/maintenance"]');
    }

    public function testEveryActionIsAPostedFormWithAToken(): void
    {
        $crawler = $this->client->request('GET', '/admin/maintenance');

        $forms = $crawler->filter('form[action^="/admin/maintenance/"]');
        $this->assertGreaterThan(10, $forms->count());
        foreach ($forms as $form) {
            $this->assertInstanceOf(DOMElement::class, $form);
            $this->assertSame('post', $form->getAttribute('method'));

            $this->client->request('GET', $form->getAttribute('action'));
            $this->assertResponseStatusCodeSame(405, $form->getAttribute('action'));
        }

        $this->assertCount($forms->count(), $crawler->filter('form[action^="/admin/maintenance/"] input[name="_token"]'));
    }

    public function testAnActionWithoutValidTokenIsRefused(): void
    {
        $this->client->request('POST', '/admin/maintenance/lock-gallery', ['_token' => 'forged']);

        $this->assertResponseStatusCodeSame(403);
        $this->assertNull($this->findConfigValue('gallery_locked'));
    }

    private function findConfigValue(string $param): ?string
    {
        $entityManager = $this->getEntityManager();
        $entityManager->clear();

        return $entityManager->find(Config::class, $param)?->getValue();
    }

    private function getEntityManager(): EntityManagerInterface
    {
        $entityManager = static::getContainer()->get(EntityManagerInterface::class);
        $this->assertInstanceOf(EntityManagerInterface::class, $entityManager);

        return $entityManager;
    }
}
