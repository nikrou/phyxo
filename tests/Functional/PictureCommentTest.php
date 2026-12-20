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

use App\Entity\Album;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Repository\CommentRepository;
use App\Tests\Factory\UserFactory;
use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

/**
 * The comment form of the picture page applies the same rules as the API (CommentMapper::submitComment()).
 */
class PictureCommentTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private Album $album;
    private Image $image;

    protected function setUp(): void
    {
        $this->client = static::createClient();

        $entityManager = $this->getEntityManager();
        $entityManager->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $entityManager->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration($entityManager->getConnection());
        $entityManager->flush();

        $this->album = $this->createAlbum('Holidays');
        $this->image = $this->createImage('Beach', [$this->album]);
        $entityManager->flush();

        $this->client->loginUser($this->createMember());
    }

    public function testMemberPostsAComment(): void
    {
        $this->postComment('Nice beach');

        $this->assertResponseRedirects($this->getPictureUrl());
        $comments = $this->getCommentRepository()->findBy(['image' => $this->image->getId()]);
        $this->assertCount(1, $comments);
        $this->assertSame('john', $comments[0]->getAuthor());
        $this->assertTrue($comments[0]->isValidated());
    }

    public function testSecondCommentWithinTheAntiFloodTimeIsRejected(): void
    {
        $this->postComment('Nice beach');
        $this->postComment('Nice beach again');

        $this->assertResponseIsSuccessful();
        $this->assertSelectorTextContains('#addcomment', 'Anti-flood system');
        $this->assertCount(1, $this->getCommentRepository()->findBy(['image' => $this->image->getId()]));
    }

    private function postComment(string $content): void
    {
        $crawler = $this->client->request('GET', $this->getPictureUrl());
        $this->assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="image_comment"]')->form();
        $form['image_comment[content]'] = $content;
        $this->client->submit($form);
    }

    private function getPictureUrl(): string
    {
        return sprintf('/picture/%d/album/%d', $this->image->getId(), $this->album->getId());
    }

    private function getCommentRepository(): CommentRepository
    {
        /** @var CommentRepository $commentRepository */
        $commentRepository = static::getContainer()->get(CommentRepository::class);

        return $commentRepository;
    }

    private function createMember(): User
    {
        $userInfos = ['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7];

        UserFactory::new(['username' => 'guest'])->withUserInfos([...$userInfos, 'status' => UserStatusType::GUEST])->create();

        return UserFactory::new(['username' => 'john', 'mail_address' => 'john@example.com'])
            ->withUserInfos([...$userInfos, 'status' => UserStatusType::NORMAL, 'level' => UserPrivacyLevelType::DEFAULT])
            ->afterInstantiate(static fn (User $user) => $user->addRole('ROLE_NORMAL'))
            ->create();
    }

    /**
     * Comments are activated and not moderated there, with an anti-flood time of 60 seconds (include/config_default.inc.php).
     */
    private function insertInstallationConfiguration(Connection $connection): void
    {
        $prefix = $_SERVER['DATABASE_PREFIX'] ?? 'phyxo_';
        $sql = (string) file_get_contents(static::getContainer()->getParameter('kernel.project_dir') . '/install/config.sql');
        $sql = preg_replace('/^--.*$/m', '', $sql);
        foreach (array_filter(array_map(trim(...), explode(";\n", (string) $sql))) as $query) {
            $connection->executeStatement(str_replace('phyxo_', $prefix, rtrim($query, ';')));
        }
    }
}
