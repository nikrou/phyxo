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

use App\Entity\Config;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use Override;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminGalleryAddressTest extends WebTestCase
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

    public function testTheDetectedAddressIsProposedThenSaved(): void
    {
        $this->login(UserStatusType::WEBMASTER);
        $this->client->setServerParameter('HTTP_HOST', 'photos.example.com');

        $crawler = $this->client->request('GET', '/admin/');
        $this->assertSelectorTextContains('.alert-warning', 'The address of the gallery is not configured');
        $form = $crawler->selectButton('Save the address')->form();
        $this->assertInputValueSame('address', 'http://photos.example.com');

        $this->client->submit($form, ['address' => 'https://photos.example.com/gallery/']);
        $this->assertResponseRedirects();
        $this->assertSame('https://photos.example.com/gallery', $this->getSavedAddress());

        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'The address of the gallery has been saved.');
        $this->assertSelectorTextNotContains('body', 'The address of the gallery is not configured');
        $this->assertInputValueSame('address', 'https://photos.example.com/gallery');
    }

    #[TestWith([''])]
    #[TestWith(['photos.example.com'])]
    #[TestWith(['javascript:alert(1)'])]
    #[TestWith(['ftp://photos.example.com'])]
    #[TestWith(['https://photos.example.com/?page=1'])]
    #[TestWith(['https://user:secret@photos.example.com'])]
    #[TestWith(['https://'])]
    public function testAnInvalidAddressIsRefused(string $address): void
    {
        $this->login(UserStatusType::WEBMASTER);
        $crawler = $this->client->request('GET', '/admin/');
        $this->client->submit($crawler->selectButton('Save the address')->form(), ['address' => $address]);
        $this->client->followRedirect();

        $this->assertSelectorTextContains('.alert-error', 'The address of the gallery is not valid.');
        $this->assertNull($this->getSavedAddress());
    }

    public function testAFormOfAnotherSiteChangesNothing(): void
    {
        $this->login(UserStatusType::WEBMASTER);
        $this->client->request('POST', '/admin/gallery_address', ['address' => 'https://attacker.example', '_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->assertNull($this->getSavedAddress());
    }

    public function testOnlyAWebmasterCanChangeTheAddress(): void
    {
        $this->login(UserStatusType::ADMIN);
        $this->client->request('GET', '/admin/');
        $this->assertResponseIsSuccessful();
        $this->assertSelectorNotExists('input[name="address"]');

        $this->client->request('POST', '/admin/gallery_address', ['address' => 'https://attacker.example']);

        $this->assertResponseStatusCodeSame(Response::HTTP_FORBIDDEN);
        $this->assertNull($this->getSavedAddress());
    }

    private function login(UserStatusType $status): void
    {
        $user = $this->createUser('admin', $status);
        $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        $this->getEntityManager()->flush();
        $this->client->loginUser($user);
    }

    private function getSavedAddress(): ?string
    {
        $this->getEntityManager()->clear();

        return $this->getEntityManager()->getRepository(Config::class)->findOneBy(['param' => 'gallery_address'])?->getValue();
    }
}
