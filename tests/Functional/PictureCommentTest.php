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
use App\Entity\Comment;
use App\Entity\Image;
use App\Entity\Language;
use App\Entity\Theme;
use App\Entity\User;
use App\Enum\ConfEnum;
use App\Enum\UserPrivacyLevelType;
use App\Enum\UserStatusType;
use App\Repository\CommentRepository;
use App\Services\GalleryUrlGenerator;
use App\Tests\Factory\UserFactory;
use PHPUnit\Framework\Attributes\TestWith;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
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
        // comments are activated and not moderated there, with an anti-flood time of 60 seconds (install/config.sql)
        $this->insertInstallationConfiguration();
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

    public function testWebmasterIsNotifiedOfAValidComment(): void
    {
        $this->createWebmaster();
        $this->setConf('email_admin_on_comment', true);

        $this->postComment('Nice beach');

        $this->assertResponseRedirects($this->getPictureUrl());
        $this->assertEmailCount(1);

        $comment = $this->getCommentRepository()->findOneBy(['image' => $this->image->getId()]);
        $this->assertNotNull($comment);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'admin@example.com');
        $this->assertEmailSubjectContains($email, 'Comment by john');
        $this->assertEmailTextBodyContains($email, 'Author: john');
        $this->assertEmailTextBodyContains($email, 'Nice beach');
        $this->assertEmailTextBodyContains($email, sprintf('http://localhost/comments/0/edit/%d', $comment->getId()));
        $this->assertEmailHtmlBodyContains($email, sprintf('http://localhost/comments/0/edit/%d', $comment->getId()));
        $this->assertEmailTextBodyNotContains($email, 'This comment requires validation');
    }

    public function testTheLinksOfTheNotificationUseTheAddressOfTheGallery(): void
    {
        $this->createWebmaster();
        $this->setConf('email_admin_on_comment', true);
        /** @var GalleryUrlGenerator $galleryUrlGenerator */
        $galleryUrlGenerator = static::getContainer()->get(GalleryUrlGenerator::class);
        $galleryUrlGenerator->saveAddress('https://photos.example.com/gallery');
        $this->client->setServerParameter('HTTP_HOST', 'attacker.example');

        $this->postComment('Nice beach');

        $comment = $this->getCommentRepository()->findOneBy(['image' => $this->image->getId()]);
        $this->assertNotNull($comment);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $commentUrl = sprintf('https://photos.example.com/gallery/comments/0/edit/%d', $comment->getId());
        $this->assertEmailTextBodyContains($email, $commentUrl);
        $this->assertEmailHtmlBodyContains($email, $commentUrl);
        $this->assertEmailTextBodyNotContains($email, 'attacker.example');
        $this->assertEmailHtmlBodyNotContains($email, 'attacker.example');
    }

    public function testWebmasterIsAskedToValidateAComment(): void
    {
        $this->createWebmaster();
        $this->setConf('comments_validation', true);
        $this->setConf('email_admin_on_comment_validation', true);

        $this->postComment('Nice beach');

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'admin@example.com');
        $this->assertEmailTextBodyContains($email, 'Nice beach');
        $this->assertEmailTextBodyContains($email, 'This comment requires validation');
    }

    public function testACommentIsAcceptedWhenTheNotificationCannotBeSent(): void
    {
        $this->setConf('email_admin_on_comment', true);
        // no webmaster: the notification has no recipient

        $this->postComment('Nice beach');

        $this->assertResponseRedirects($this->getPictureUrl());
        $this->assertEmailCount(0);
        $this->assertCount(1, $this->getCommentRepository()->findBy(['image' => $this->image->getId()]));
    }

    public function testWebmasterIsNotNotifiedWhenNotificationIsOff(): void
    {
        $this->createWebmaster();
        $this->setConf('email_admin_on_comment', false);

        $this->postComment('Nice beach');

        $this->assertResponseRedirects($this->getPictureUrl());
        $this->assertEmailCount(0);
    }

    public function testAllTheAdministratorsAndWebmastersAreNotified(): void
    {
        $this->createWebmaster();
        $this->createManager('second-webmaster', 'webmaster@example.com', UserStatusType::WEBMASTER);
        $this->createManager('moderator', 'moderator@example.com', UserStatusType::ADMIN);
        $this->createManager('without-address', null, UserStatusType::ADMIN);
        $this->setConf('email_admin_on_comment', true);
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam('mail_sender_email', 'no-reply@example.com');

        $this->postComment('Nice beach');

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $recipients = array_map(static fn (Address $address): string => $address->getAddress(), $email->getTo());
        $this->assertEqualsCanonicalizing(['admin@example.com', 'webmaster@example.com', 'moderator@example.com'], $recipients);
        $this->assertEmailAddressContains($email, 'from', 'no-reply@example.com');
    }

    public function testTheNotificationOfAnEditedCommentFollowsTheSetting(): void
    {
        $this->createWebmaster();
        $this->setConf('user_can_edit_comment', true);
        $this->postComment('Nice beach');

        $this->editComment('Nice sea');
        $this->assertEmailCount(0);

        $this->setConf('email_admin_on_comment_edition', true);
        $this->editComment('Nice sunset');

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailAddressContains($email, 'to', 'admin@example.com');
        $this->assertEmailSubjectContains($email, 'A comment has been edited');
        $this->assertEmailTextBodyContains($email, 'Author: john');
        $this->assertEmailTextBodyContains($email, 'Nice sunset');
        $this->assertSame('Nice sunset', $this->getOnlyComment()->getContent());
    }

    public function testACommentEditedByItsAuthorIsValidatedAgain(): void
    {
        $webmaster = $this->createWebmaster();
        $this->setConf('user_can_edit_comment', true);
        $this->setConf('email_admin_on_comment_validation', true);
        $this->setConf('email_admin_on_comment_edition', true);
        $this->postComment('Nice beach');
        $this->setConf('comments_validation', true);

        $this->editComment('Buy my watches');

        $this->assertEmailCount(1);
        $email = $this->getMailerMessage();
        $this->assertInstanceOf(Email::class, $email);
        $this->assertEmailTextBodyContains($email, 'Buy my watches');
        $this->assertEmailTextBodyContains($email, 'This comment requires validation');
        $this->assertFalse($this->getOnlyComment()->isValidated());
        $this->client->followRedirect();
        $this->assertSelectorTextContains('.alert-success', 'An administrator must authorize your comment before it is visible.');

        $comment = $this->getOnlyComment()->setValidated(true);
        $this->getCommentRepository()->addOrUpdateComment($comment);
        $this->client->loginUser($webmaster);
        $this->editComment('Moderated');
        $this->assertTrue($this->getOnlyComment()->isValidated());
    }

    #[TestWith([true, 1])]
    #[TestWith([false, 0])]
    public function testTheNotificationOfADeletedCommentFollowsTheSetting(bool $notify, int $emails): void
    {
        $this->createWebmaster();
        $this->setConf('user_can_delete_comment', true);
        $this->setConf('email_admin_on_comment_deletion', $notify);
        $this->postComment('Nice beach');
        $commentId = $this->getOnlyComment()->getId();

        $this->deleteComment();

        $this->assertEmailCount($emails);
        $this->assertCount(0, $this->getCommentRepository()->findBy(['image' => $this->image->getId()]));
        if ($notify) {
            $email = $this->getMailerMessage();
            $this->assertInstanceOf(Email::class, $email);
            $this->assertEmailSubjectContains($email, 'one user comment deleted');
            $this->assertEmailTextBodyContains($email, 'Author: john');
            $this->assertEmailTextBodyContains($email, sprintf('This author removed the comment with id %d', $commentId));
        }
    }

    public function testAnAdministratorIsNotNotifiedOfTheirOwnChanges(): void
    {
        $webmaster = $this->createWebmaster();
        $this->setConf('email_admin_on_comment_edition', true);
        $this->setConf('email_admin_on_comment_deletion', true);
        $this->postComment('Nice beach');
        $this->client->loginUser($webmaster);

        $this->editComment('Moderated');
        $this->assertEmailCount(0);
        $this->assertSame('Moderated', $this->getOnlyComment()->getContent());

        $this->deleteComment();
        $this->assertEmailCount(0);
        $this->assertCount(0, $this->getCommentRepository()->findBy(['image' => $this->image->getId()]));
    }

    private function editComment(string $content): void
    {
        $crawler = $this->client->request('GET', sprintf('/comments/0/edit/%d', $this->getOnlyComment()->getId()));
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[name="edit_comment"]')->form(), ['edit_comment[content]' => $content]);
        $this->assertResponseRedirects();
    }

    private function deleteComment(): void
    {
        $crawler = $this->client->request('GET', '/comments');
        $this->assertResponseIsSuccessful();
        $this->client->submit($crawler->filter('form[name="delete_comment"]')->form());
        $this->assertResponseRedirects();
    }

    private function getOnlyComment(): Comment
    {
        $this->getEntityManager()->clear();
        $comments = $this->getCommentRepository()->findBy(['image' => $this->image->getId()]);
        $this->assertCount(1, $comments);

        return $comments[0];
    }

    private function postComment(string $content): void
    {
        $crawler = $this->client->request('GET', $this->getPictureUrl());
        $this->assertResponseIsSuccessful();

        $form = $crawler->filter('form[name="image_comment"]')->form();
        $form['image_comment[content]'] = $content;
        $this->client->submit($form);
    }

    /**
     * In database: each request of the client boots a new kernel.
     */
    private function setConf(string $param, bool $value): void
    {
        /** @var Conf $conf */
        $conf = static::getContainer()->get(Conf::class);
        $conf->addOrUpdateParam($param, $value, ConfEnum::BOOLEAN);
    }

    private function createWebmaster(): User
    {
        return $this->createManager('admin', 'admin@example.com', UserStatusType::WEBMASTER);
    }

    private function createManager(string $username, ?string $mailAddress, UserStatusType $status): User
    {
        return UserFactory::new(['username' => $username, 'mail_address' => $mailAddress])
            ->withUserInfos(['theme' => 'treflez', 'language' => 'en_GB', 'nb_image_page' => 15, 'recent_period' => 7, 'status' => $status])
            ->afterInstantiate(static fn (User $user) => $user->addRole(User::getRoleFromStatus($status)))
            ->create();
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
}
