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

use App\Entity\Comment;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\UserStatusType;
use DateTime;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Zenstruck\Foundry\Test\Factories;
use Zenstruck\Foundry\Test\ResetDatabase;

class CommentPermissionTest extends WebTestCase
{
    use ResetDatabase;
    use Factories;
    use GalleryFixturesTrait;

    private KernelBrowser $client;
    private int $commentId;

    protected function setUp(): void
    {
        $this->client = static::createClient();
        $this->getEntityManager()->persist(new Theme()->setId('treflez')->setName('Treflez'));
        $this->getEntityManager()->persist(new Language()->setId('en_GB')->setName('English'));
        $this->insertInstallationConfiguration();
        $users = [$this->createUser('guest', UserStatusType::GUEST), $this->createUser('admin', UserStatusType::ADMIN), $this->createUser('mary'), $this->createUser('john')];
        foreach ($users as $user) {
            $user->getUserInfos()->setTheme('treflez')->setLanguage('en_GB');
        }

        $comment = new Comment();
        $comment->setImage($this->createImage('Beach', [$this->createAlbum('Holidays')]))->setUser($users[3])->setAuthor('john');
        $comment->setAnonymousId('127.0.0.1')->setContent('Nice')->setDate(new DateTime())->setValidated(false);
        $this->getEntityManager()->persist($comment);
        $this->getEntityManager()->flush();
        $this->commentId = $comment->getId();
    }

    /**
     * @return iterable<string, array{?string, string}>
     */
    public static function refusedActions(): iterable
    {
        foreach (['delete', 'validate', 'update'] as $action) {
            yield 'visitor, ' . $action => [null, $action];
            yield 'other user, ' . $action => ['mary', $action];
        }

        yield 'author, validate' => ['john', 'validate'];
    }

    #[DataProvider('refusedActions')]
    public function testACommentIsNotChangedByAUserWithoutTheRight(?string $username, string $action): void
    {
        $this->send($username, $action);

        $this->getEntityManager()->clear();
        $comment = $this->getEntityManager()->find(Comment::class, $this->commentId);
        $this->assertNotNull($comment);
        $this->assertFalse($comment->isValidated());
        $this->assertSame('Nice', $comment->getContent());
    }

    public function testAnAdministratorValidatesThenDeletesAComment(): void
    {
        $this->send('admin', 'validate');
        $this->assertResponseRedirects('/comments');
        $this->getEntityManager()->clear();
        $this->assertTrue($this->getEntityManager()->find(Comment::class, $this->commentId)?->isValidated());

        $this->send('admin', 'delete');
        $this->assertResponseRedirects('/comments');
        $this->getEntityManager()->clear();
        $this->assertNull($this->getEntityManager()->find(Comment::class, $this->commentId));
    }

    private function send(?string $username, string $action): void
    {
        if ($username !== null) {
            $user = $this->getEntityManager()->getRepository(User::class)->findOneBy(['username' => $username]);
            $this->assertNotNull($user);
            $this->client->loginUser($user);
        }

        $form = $action === 'update' ? 'edit_comment' : $action . '_comment';
        $data = ['redirect' => '/comments', '_token' => 'csrf-token'];
        $data += $action === 'update' ? ['content' => 'Forged'] : ['id' => (string) $this->commentId];
        $this->client->request('POST', sprintf('/comments/%s/%d', $action, $this->commentId), [$form => $data], [], ['HTTP_ORIGIN' => 'http://localhost']);
    }
}
