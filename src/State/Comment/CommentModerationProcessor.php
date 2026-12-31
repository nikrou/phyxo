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

namespace App\State\Comment;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Comment;
use App\ApiResource\Input\UpdateCommentInput;
use App\DataMapper\CommentMapper;
use App\Entity\Comment as CommentEntity;
use App\Repository\CommentRepository;
use App\Repository\UserCacheRepository;
use App\Security\AppUserService;
use DateTime;
use Override;
use Phyxo\Conf;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * Same rules as the gallery pages.
 *
 * @implements ProcessorInterface<UpdateCommentInput|Comment, Comment|null>
 */
final readonly class CommentModerationProcessor implements ProcessorInterface
{
    public function __construct(
        private CommentMapper $commentMapper,
        private CommentRepository $commentRepository,
        private UserCacheRepository $userCacheRepository,
        private AppUserService $appUserService,
        private Conf $conf,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?Comment
    {
        $id = $uriVariables['id'] ?? null;
        $comment = is_int($id) ? $this->commentRepository->find($id) : null;
        if (!$comment instanceof CommentEntity) {
            throw new NotFoundHttpException('Comment not found.');
        }

        $authorId = (int) $comment->getUser()?->getId();

        if ($operation instanceof DeleteOperationInterface) {
            $this->denyUnless('delete', $authorId);
            $this->commentMapper->deleteComment($comment);

            return null;
        }

        if (!$data instanceof UpdateCommentInput) {
            return null;
        }

        if ($data->content !== null) {
            $this->denyUnless('edit', $authorId);
            $comment->setContent(trim($data->content));

            // an edited comment has to be checked again
            if ($this->conf['comments_validation'] && !$this->appUserService->isAdmin()) {
                $comment->setValidated(false);
                $comment->setValidationDate(null);
            }
        }

        if ($data->validated !== null) {
            $this->denyUnless('validate', $authorId);
            $comment->setValidated($data->validated);
            $comment->setValidationDate($data->validated ? new DateTime() : null);
        }

        if ($data->content !== null) {
            $this->commentMapper->editComment($comment);
        } else {
            $this->commentRepository->addOrUpdateComment($comment);
            $this->userCacheRepository->invalidateNumberAvailableComments();
        }

        return Comment::fromEntity($comment);
    }

    private function denyUnless(string $action, int $authorId): void
    {
        if (!$this->appUserService->canManageComment($action, $authorId)) {
            throw new AccessDeniedException(sprintf('You are not allowed to %s this comment.', $action));
        }
    }
}
