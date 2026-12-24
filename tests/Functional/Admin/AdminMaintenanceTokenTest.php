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

namespace App\Tests\Functional\Admin;

use App\Entity\Language;
use App\Entity\Tag;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\RouterInterface;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminMaintenanceTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $admin = $this->createUser('admin', UserStatusType::WEBMASTER);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $this->createTag('Unused', []);
        $this->client->loginUser($admin);
    }

    public function testALinkDoesNothing(): void
    {
        $this->client->request('GET', '/admin/maintenace/delete_orphan_tags');

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertSame(1, $this->countTags());
    }

    public function testAFormOfAnotherSiteDoesNothing(): void
    {
        $this->client->request('POST', '/admin/maintenace/delete_orphan_tags', ['_token' => 'forged']);

        $this->assertResponseRedirects('/admin/maintenace');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
        $this->assertSame(1, $this->countTags());
    }

    public function testAFormOfAnotherSiteDoesNotDeleteTheResizedImages(): void
    {
        $this->client->request('POST', '/admin/maintenance/derivatives/custom', ['_token' => 'forged']);

        $this->assertResponseRedirects('/admin/maintenace');
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');
    }

    public function testTheButtonOfThePageDeletesTheOrphanTags(): void
    {
        $crawler = $this->client->request('GET', '/admin/maintenace');
        $this->client->submit($crawler->selectButton('Delete orphan tags')->form());

        $this->assertResponseRedirects('/admin/maintenace');
        $this->assertSame(0, $this->countTags());
    }

    public function testThePageDoesNotOfferToLockTheGallery(): void
    {
        $crawler = $this->client->request('GET', '/admin/maintenace');

        $this->assertResponseIsSuccessful();
        $this->assertCount(0, $crawler->filter('[formaction*="lock_gallery"]'));
    }

    /**
     * The actions are not sent: some of them change the files of the project.
     */
    public function testEveryActionOfThePageIsAButtonWhoseLinkIsRefused(): void
    {
        $crawler = $this->client->request('GET', '/admin/maintenace');
        $this->assertCount(0, $crawler->filter('a[href^="/admin/maintenace/"], a[href^="/admin/maintenance/"]'));

        $buttons = $crawler->filter('button[formaction]');
        $this->assertGreaterThan(20, $buttons->count());

        /** @var RouterInterface $router */
        $router = static::getContainer()->get('router');
        foreach ($buttons->extract(['formaction']) as $url) {
            $router->getContext()->setMethod('POST');
            $this->assertArrayHasKey('_route', $router->match($url));

            $router->getContext()->setMethod('GET');
            try {
                $router->match($url);
                $this->fail(sprintf('%s accepts a link', $url));
            } catch (MethodNotAllowedException $e) {
                $this->assertSame(['POST'], $e->getAllowedMethods());
            }
        }
    }

    private function countTags(): int
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(Tag::class)->count();
    }
}
