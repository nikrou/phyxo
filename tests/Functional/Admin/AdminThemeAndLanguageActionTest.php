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
use App\Entity\Theme;
use App\Entity\UserInfos;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The actions sent here only change the database: activating a theme, or deleting a theme or a language, changes the files of the project.
 */
class AdminThemeAndLanguageActionTest extends WebTestCase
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
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        foreach ($this->getEntityManager()->getRepository(UserInfos::class)->findBy(['status' => UserStatusType::GUEST]) as $guestInfos) {
            $guestInfos->setTheme('treflez')->setLanguage('en_GB');
        }
        $this->getEntityManager()->persist(new Theme()->setId('other')->setName('Other'));
        $this->getEntityManager()->flush();
        $this->client->loginUser($admin);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function actions(): iterable
    {
        yield 'theme' => ['/admin/themes/deactivate/other'];
        yield 'language' => ['/admin/languages/activate/fr_FR'];
    }

    #[DataProvider('actions')]
    public function testALinkChangesNothing(string $url): void
    {
        $this->client->request('GET', $url);

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertNothingChanged();
    }

    #[DataProvider('actions')]
    public function testAFormOfAnotherSiteChangesNothing(string $url): void
    {
        $this->client->request('POST', $url, ['_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('body', 'Invalid security token, please try again');
        $this->assertNothingChanged();
    }

    public function testTheButtonsOfAThemeSendAToken(): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        /** @var RequestStack $requestStack */
        $requestStack = static::getContainer()->get('request_stack');
        $requestStack->push($request);
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');
        $twig->disableStrictVariables();
        $actions = ['activate' => '/activate-url', 'deactivate' => '/deactivate-url', 'set_default' => '/default-url', 'delete' => '/delete-url'];

        // the project has only one theme, whose list shows none of these buttons
        $html = $twig->load('themes_installed.html.twig')->renderBlock('content', [
            'theme_states' => ['active', 'inactive'],
            'themes' => [
                [...$actions, 'ID' => 'one', 'NAME' => 'One', 'state' => 'active', 'DEACTIVABLE' => true, 'IS_DEFAULT' => false],
                [...$actions, 'ID' => 'two', 'NAME' => 'Two', 'state' => 'inactive', 'ACTIVABLE' => true, 'DELETABLE' => true, 'IS_DEFAULT' => false],
            ],
        ]);

        $crawler = new Crawler($html, 'http://localhost/');
        foreach (['Activate' => '/activate-url', 'Deactivate' => '/deactivate-url', 'Default' => '/default-url', 'Delete' => '/delete-url'] as $label => $url) {
            $form = $crawler->selectButton($label)->form();
            $this->assertSame('POST', $form->getMethod());
            $this->assertSame('http://localhost' . $url, $form->getUri());
            $this->assertNotEmpty($form->get('_token')->getValue());
        }
    }

    public function testALanguageIsActivatedFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/admin/languages');
        $this->client->submit($crawler->filter('button[formaction="/admin/languages/activate/fr_FR"]')->form());

        $this->assertResponseRedirects('/admin/languages');
        $this->assertTrue($this->isFrenchActive());
    }

    public function testTheDeleteButtonOfALanguageSendsAToken(): void
    {
        $crawler = $this->client->request('GET', '/admin/languages');
        $form = $crawler->filter('button[formaction="/admin/languages/delete/fr_FR"]')->form();

        $this->assertSame('POST', $form->getMethod());
        $this->assertNotEmpty($form->get('_token')->getValue());
    }

    private function assertNothingChanged(): void
    {
        $this->assertFalse($this->isFrenchActive());
        $this->assertNotNull($this->getEntityManager()->find(Theme::class, 'other'));
    }

    private function isFrenchActive(): bool
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->find(Language::class, 'fr_FR') !== null;
    }
}
