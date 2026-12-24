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

use App\Entity\Caddie;
use App\Entity\Comment;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Tests\Functional\GalleryFixturesTrait;
use DateTime;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpFoundation\Response;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class AdminCommentAndBatchTokenTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private int $imageId;
    private int $commentId;

    #[Override]
    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $admin = $this->createUser('admin', UserStatusType::ADMIN);
        $admin->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');

        $beach = $this->createImage('Beach', [$this->createAlbum('Holidays')]);
        $this->imageId = $beach->getId();

        $comment = new Comment();
        $comment->setImage($beach)->setUser($admin)->setAuthor('admin')->setAnonymousId('127.0.0.1')->setContent('Nice')->setDate(new DateTime())->setValidated(false);
        $this->getEntityManager()->persist($comment);

        $caddie = new Caddie();
        $caddie->setUser($admin);
        $caddie->setImage($beach);
        $this->getEntityManager()->persist($caddie);
        $this->getEntityManager()->flush();

        $this->commentId = $comment->getId();
        // the collections of the entities kept in memory do not hold the new rows
        $this->getEntityManager()->clear();
        $this->client->loginUser($admin);
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>}>
     */
    public static function actions(): iterable
    {
        yield 'validate a comment' => ['/admin/comments/update/pending', ['comments' => ['COMMENT'], 'validate' => 'Validate']];
        yield 'reject a comment' => ['/admin/comments/update/pending', ['comments' => ['COMMENT'], 'reject' => 'Reject']];
        yield 'change the level of photos' => ['/admin/batch/global', ['selection' => ['IMAGE'], 'selectAction' => 'level', 'level' => '8']];
        yield 'delete photos' => ['/admin/batch/global', ['selection' => ['IMAGE'], 'selectAction' => 'delete', 'confirm_deletion' => '1']];
        yield 'change photos one by one' => ['/admin/batch/unit', ['element_ids' => 'IMAGE', 'name-IMAGE' => 'Forged', 'level-IMAGE' => '8']];
        yield 'empty the caddie' => ['/admin/batch/global/empty_caddie', []];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('actions')]
    public function testAFormOfAnotherSiteChangesNothing(string $url, array $data): void
    {
        $ids = ['COMMENT' => (string) $this->commentId, 'IMAGE' => (string) $this->imageId];
        $data = json_decode(strtr(json_encode($data, JSON_THROW_ON_ERROR), $ids), true, flags: JSON_THROW_ON_ERROR);

        $this->client->request('POST', $url, [...$data, '_token' => 'forged']);

        $this->assertResponseRedirects();
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-error', 'Invalid security token, please try again');

        $this->getEntityManager()->clear();
        $this->assertFalse($this->getEntityManager()->find(Comment::class, $this->commentId)?->isValidated());
        $image = $this->getEntityManager()->find(Image::class, $this->imageId);
        $this->assertSame('Beach', $image?->getName());
        $this->assertSame(UserPrivacyLevelType::DEFAULT, $image->getLevel());
        $this->assertSame(1, $this->countCaddie());
    }

    public function testALinkDoesNotEmptyTheCaddie(): void
    {
        $this->client->request('GET', '/admin/batch/global/empty_caddie');

        $this->assertResponseStatusCodeSame(Response::HTTP_METHOD_NOT_ALLOWED);
        $this->assertSame(1, $this->countCaddie());
    }

    public function testTheButtonEmptiesTheCaddie(): void
    {
        $crawler = $this->client->request('GET', '/admin/batch/global/0/caddie');
        $this->client->submit($crawler->selectButton('Empty caddie')->form());

        $this->assertResponseRedirects();
        $this->assertSame(0, $this->countCaddie());
    }

    public function testAPendingCommentIsValidatedFromTheList(): void
    {
        $crawler = $this->client->request('GET', '/admin/comments/pending');
        $form = $crawler->selectButton('Validate')->form();
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'comments' => [$this->commentId]]);

        $this->assertResponseRedirects();
        $this->getEntityManager()->clear();
        $this->assertTrue($this->getEntityManager()->find(Comment::class, $this->commentId)?->isValidated());
    }

    public function testTheLevelOfPhotosIsChangedFromTheBatchManager(): void
    {
        $crawler = $this->client->request('GET', '/admin/batch/global/0/all_photos');
        $form = $crawler->selectButton('Apply action')->form();
        $this->client->request('POST', $form->getUri(), [...$form->getPhpValues(), 'selection' => [$this->imageId], 'selectAction' => 'level', 'level' => '8']);

        $this->getEntityManager()->clear();
        $this->assertSame(UserPrivacyLevelType::ADMINS, $this->getEntityManager()->find(Image::class, $this->imageId)?->getLevel());
    }

    public function testAPhotoIsChangedFromTheUnitMode(): void
    {
        $this->client->request('GET', '/admin/batch/global/0/caddie');
        $crawler = $this->client->request('GET', '/admin/batch/unit');
        $this->client->submit($crawler->selectButton('Submit')->form(['name-' . $this->imageId => 'Sea']));

        $this->assertResponseRedirects();
        $this->getEntityManager()->clear();
        $this->assertSame('Sea', $this->getEntityManager()->find(Image::class, $this->imageId)?->getName());
    }

    private function countCaddie(): int
    {
        return $this->getEntityManager()->getRepository(Caddie::class)->count();
    }
}
