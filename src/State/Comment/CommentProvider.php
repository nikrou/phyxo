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

use ApiPlatform\Metadata\CollectionOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\Pagination\Pagination;
use ApiPlatform\State\Pagination\TraversablePaginator;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\Comment;
use App\Entity\Comment as CommentEntity;
use App\Repository\CommentRepository;
use App\Security\AppUserService;
use App\State\Image\VisibleImageFinder;
use ArrayIterator;
use Override;
use Phyxo\Conf;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Only the comments of images the user can see; the pending ones only to administrators.
 *
 * @implements ProviderInterface<Comment>
 */
final readonly class CommentProvider implements ProviderInterface
{
    public function __construct(
        private VisibleImageFinder $visibleImageFinder,
        private CommentRepository $commentRepository,
        private AppUserService $appUserService,
        private Pagination $pagination,
        private Conf $conf,
    ) {
    }

    /**
     * @return Comment|TraversablePaginator<Comment>|null
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): Comment|TraversablePaginator|null
    {
        if (!$this->conf['activate_comments']) {
            throw new NotFoundHttpException('Comments are disabled.');
        }

        $isAdmin = $this->appUserService->isAdmin();

        if (!$operation instanceof CollectionOperationInterface) {
            $id = $uriVariables['id'] ?? null;
            $comment = is_int($id) ? $this->commentRepository->find($id) : null;
            if (!$comment instanceof CommentEntity || (!$isAdmin && !$comment->isValidated())) {
                return null;
            }

            // the image must be visible to the user, otherwise the comment does not exist for them
            $this->visibleImageFinder->find($comment->getImage()?->getId());

            return Comment::fromEntity($comment);
        }

        [$image] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);
        $imageId = (int) $image->getId();
        $page = $this->pagination->getPage($context);
        $offset = $this->pagination->getOffset($operation, $context);
        $limit = $this->pagination->getLimit($operation, $context);

        return new TraversablePaginator(
            new ArrayIterator(array_map(
                Comment::fromEntity(...),
                $this->commentRepository->getCommentsForImagePerPage($imageId, $isAdmin, $limit, $offset)
            )),
            $page,
            $limit,
            $this->commentRepository->countForImage($imageId, $isAdmin),
        );
    }
}
