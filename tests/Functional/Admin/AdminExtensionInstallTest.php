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
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * A webmaster who follows a link or opens a page of another site must not install anything.
 */
class AdminExtensionInstallTest extends WebTestCase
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
        $this->client->loginUser($this->createUser('boss', UserStatusType::WEBMASTER));
    }

    /**
     * @return iterable<string, array{string, array<string, string>}>
     */
    public static function extensions(): iterable
    {
        yield 'plugins' => ['plugins', ['install' => '/install-url']];
        yield 'themes' => ['themes', ['install' => '/install-url']];
        yield 'languages' => ['languages', ['URL_INSTALL' => '/install-url']];
    }

    /**
     * @param array<string, string> $extension
     */
    #[DataProvider('extensions')]
    public function testALinkDoesNotInstall(string $category, array $extension): void
    {
        $this->client->request('GET', sprintf('/admin/%s/install/0', $category));

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
    }

    /**
     * @param array<string, string> $extension
     */
    #[DataProvider('extensions')]
    public function testAFormOfAnotherSiteDoesNotInstall(string $category, array $extension): void
    {
        $this->client->request('POST', sprintf('/admin/%s/install/0', $category), ['_token' => 'forged']);

        $this->assertResponseRedirects(sprintf('/admin/%s/new', $category));
        $session = $this->client->getRequest()->getSession();
        $this->assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $this->assertSame(['Invalid security token, please try again'], $session->getFlashBag()->peek('error'));
    }

    /**
     * @param array<string, string> $extension
     */
    #[DataProvider('extensions')]
    public function testTheInstallButtonSendsAToken(string $category, array $extension): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        /** @var RequestStack $requestStack */
        $requestStack = static::getContainer()->get('request_stack');
        $requestStack->push($request);
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');
        $twig->disableStrictVariables();

        // the page itself reads the list of extensions from the server of Phyxo
        $html = $twig->load($category . '_new.html.twig')->renderBlock('content', [$category => [$extension]]);

        $form = new Crawler($html, 'http://localhost/')->selectButton('Install')->form();
        $this->assertSame('POST', $form->getMethod());
        $this->assertSame('http://localhost/install-url', $form->getUri());
        $this->assertNotEmpty($form->get('_token')->getValue());
    }
}
