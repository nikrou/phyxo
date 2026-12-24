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
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The page itself is not requested: it calls the site of Phyxo and writes the file that starts the update mode.
 */
class AdminUpdateTokenTest extends WebTestCase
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
        $this->client->loginUser($admin);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function steps(): iterable
    {
        yield 'minor update' => [2];
        yield 'major update' => [3];
    }

    #[DataProvider('steps')]
    public function testAFormOfAnotherSiteDoesNotStartTheUpdate(int $step): void
    {
        $updateMode = static::getContainer()->getParameter('update_mode');
        $this->assertIsString($updateMode);
        $wasInUpdateMode = file_exists($updateMode);

        $this->client->request('POST', '/admin/update/' . $step, ['upgrade_to' => '0.0.0', '_token' => 'forged']);

        $this->assertResponseRedirects('/admin/update');
        $session = $this->client->getRequest()->getSession();
        $this->assertInstanceOf(FlashBagAwareSessionInterface::class, $session);
        $this->assertSame(['Invalid security token, please try again'], $session->getFlashBag()->peek('error'));
        $this->assertSame($wasInUpdateMode, file_exists($updateMode));
    }

    #[DataProvider('steps')]
    public function testTheFormOfThePageSendsAToken(int $step): void
    {
        $request = new Request();
        $request->setSession(new Session(new MockArraySessionStorage()));
        /** @var RequestStack $requestStack */
        $requestStack = static::getContainer()->get('request_stack');
        $requestStack->push($request);
        /** @var Environment $twig */
        $twig = static::getContainer()->get('twig');

        $html = $twig->load('updates_core.html.twig')->renderBlock('content', [
            'STEP' => $step,
            'UPGRADE_TO' => '9.9.9',
            'RELEASE_URL' => 'https://www.phyxo.net/releases/9.9.9',
            'missing' => ['plugins' => '', 'themes' => '', 'languages' => ''],
        ]);

        $form = new Crawler($html, 'http://localhost/')->selectButton('Update to Phyxo 9.9.9')->form();
        $this->assertSame('POST', $form->getMethod());
        $this->assertNotEmpty($form->get('_token')->getValue());
    }
}
