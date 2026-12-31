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

namespace App\DataMapper;

use App\Entity\Comment;
use App\Entity\Image;
use App\Entity\User;
use App\Events\CommentEvent;
use App\Exception\CommentRejectedException;
use App\Repository\CommentRepository;
use App\Repository\UserCacheRepository;
use App\Repository\UserRepository;
use App\Security\AppUserService;
use DateInterval;
use DateTime;
use Phyxo\Conf;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;
use Throwable;

class CommentMapper
{
    public function __construct(
        private Conf $conf,
        private readonly EventDispatcherInterface $eventDispatcher,
        private readonly TranslatorInterface $translator,
        private readonly UserRepository $userRepository,
        private readonly UserCacheRepository $userCacheRepository,
        private readonly CommentRepository $commentRepository,
        private readonly AppUserService $appUserService,
        private readonly LoggerInterface $logger,
    ) {
    }

    public function getRepository(): CommentRepository
    {
        return $this->commentRepository;
    }

    public function getUser(): ?User
    {
        return $this->appUserService->getUser();
    }

    /**
     * Applies the gallery rules (guest author name, email, website, anti-flood, moderation).
     * Whether the user may see and comment the image must be checked by the caller.
     *
     * @throws CommentRejectedException
     */
    public function submitComment(Image $image, string $content, ?string $author = null, ?string $email = null, ?string $websiteUrl = null, ?string $ip = null): Comment
    {
        $user = $this->appUserService->getUser();
        if (!$user instanceof User) {
            throw new CommentRejectedException([]);
        }

        $isAdmin = $this->appUserService->isAdmin();
        $reasons = [];
        $content = trim($content);
        $author = trim((string) $author);
        $email = trim((string) $email);
        $websiteUrl = trim(strip_tags((string) $websiteUrl));

        if ($this->appUserService->isGuest()) {
            if ($author === '') {
                if ($this->conf['comments_author_mandatory']) {
                    $reasons[] = $this->translator->trans('Username is mandatory');
                }

                $author = 'guest';
            } elseif ($this->userRepository->isUserExists($author)) {
                // a guest cannot impersonate a registered user
                $reasons[] = $this->translator->trans('This login is already used by another user');
            }
        } else {
            $author = $user->getUserIdentifier();
        }

        if ($content === '') {
            $reasons[] = $this->translator->trans('Comment is empty');
        }

        if ($websiteUrl !== '') {
            if (!$this->conf['comments_enable_website']) {
                $reasons[] = $this->translator->trans('Your website URL is invalid');
            } else {
                if (!preg_match('/^https?:\/\//i', $websiteUrl)) {
                    $websiteUrl = 'http://' . $websiteUrl;
                }

                if (filter_var($websiteUrl, FILTER_VALIDATE_URL) === false) {
                    $reasons[] = $this->translator->trans('Your website URL is invalid');
                }
            }
        }

        if ($email === '') {
            $email = (string) $user->getMailAddress();
            if ($email === '' && $this->conf['comments_email_mandatory']) {
                $reasons[] = $this->translator->trans('Email address is missing. Please specify an email address.');
            }
        } elseif (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $reasons[] = $this->translator->trans('mail address must be like xxx@yyy.eee (example : jack@altern.org)');
        }

        $anonymousId = md5((string) $ip);
        $antiFloodTime = is_numeric($this->conf['anti-flood_time']) ? (int) $this->conf['anti-flood_time'] : 0;
        if ($reasons === [] && $antiFloodTime > 0 && !$isAdmin) {
            $since = new DateTime()->sub(new DateInterval(sprintf('PT%dS', $antiFloodTime)));
            // guests share the same user: tell them apart by their address
            if ($this->getRepository()->doestAuthorPostMessageAfterThan((int) $user->getId(), $since, $this->appUserService->isGuest() ? $anonymousId : null)) {
                $reasons[] = $this->translator->trans('Anti-flood system : please wait for a moment before trying to post another comment');
            }
        }

        if ($reasons !== []) {
            throw new CommentRejectedException($reasons);
        }

        $validated = !$this->conf['comments_validation'] || $isAdmin;
        $now = new DateTime();

        $comment = new Comment();
        $comment->setImage($image);
        $comment->setUser($user);
        $comment->setAuthor($author);
        $comment->setContent($content);
        $comment->setEmail($email);
        $comment->setWebsiteUrl($websiteUrl);
        $comment->setAnonymousId($anonymousId);
        $comment->setDate($now);
        $comment->setValidated($validated);
        if ($validated) {
            $comment->setValidationDate($now);
        }

        $this->getRepository()->addOrUpdateComment($comment);
        $this->userCacheRepository->invalidateNumberAvailableComments();

        $action = $validated ? 'validate' : 'moderate';
        if (($this->conf['email_admin_on_comment'] && $validated) || ($this->conf['email_admin_on_comment_validation'] && !$validated)) {
            $this->notifyAdministrators(new CommentEvent([
                'id' => $comment->getId(),
                'author' => $author,
                'content' => $content,
                'email' => $email,
                'website_url' => $websiteUrl,
                'image_id' => $image->getId(),
            ], $action));
        }

        return $comment;
    }

    /**
     * Whether the user may edit the comment must be checked by the caller.
     */
    public function editComment(Comment $comment): void
    {
        $isAdmin = $this->appUserService->isAdmin();
        $toValidate = $this->conf['comments_validation'] && !$isAdmin;
        if ($toValidate) {
            $comment->setValidated(false);
            $comment->setValidationDate(null);
        }

        $this->commentRepository->addOrUpdateComment($comment);
        $this->userCacheRepository->invalidateNumberAvailableComments();

        if ($isAdmin) {
            return;
        }

        // one email only: the one that asks for the validation also gives the new text
        if ($toValidate && $this->conf['email_admin_on_comment_validation']) {
            $action = 'moderate';
        } elseif ($this->conf['email_admin_on_comment_edition']) {
            $action = 'edit';
        } else {
            return;
        }

        $this->notifyAdministrators(new CommentEvent([
            'id' => $comment->getId(),
            'author' => $comment->getAuthor(),
            'content' => $comment->getContent(),
            'email' => $comment->getEmail(),
        ], $action));
    }

    /**
     * Whether the user may delete the comment must be checked by the caller.
     */
    public function deleteComment(Comment $comment): void
    {
        $id = (int) $comment->getId();
        $this->commentRepository->deleteByIds([$id]);
        $this->userCacheRepository->invalidateNumberAvailableComments();

        if ($this->conf['email_admin_on_comment_deletion'] && !$this->appUserService->isAdmin()) {
            $this->notifyAdministrators(new CommentEvent(['ids' => [$id], 'author' => $comment->getAuthor()], 'delete'));
        }
    }

    private function notifyAdministrators(CommentEvent $commentEvent): void
    {
        // the comment is already saved: a gallery that cannot send emails must not show an error to its author
        try {
            $this->eventDispatcher->dispatch($commentEvent);
        } catch (Throwable $throwable) {
            $this->logger->error('Unable to notify the administrators of a comment', ['exception' => $throwable]);
        }
    }
}
