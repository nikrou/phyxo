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

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Comment;
use App\ApiResource\Input\CreateCommentInput;
use App\DataMapper\CommentMapper;
use App\Entity\Album;
use App\Exception\CommentRejectedException;
use App\Repository\AlbumRepository;
use App\Security\AppUserService;
use App\State\Image\VisibleImageFinder;
use Override;
use Phyxo\Conf;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<CreateCommentInput, Comment>
 */
final readonly class CreateCommentProcessor implements ProcessorInterface
{
    public function __construct(
        private VisibleImageFinder $visibleImageFinder,
        private AlbumRepository $albumRepository,
        private CommentMapper $commentMapper,
        private AppUserService $appUserService,
        private Conf $conf,
    ) {
    }

    /**
     * @param array<string, mixed>&array{request?: Request} $context
     */
    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): Comment
    {
        if (!$this->conf['activate_comments']) {
            throw new NotFoundHttpException('Comments are disabled.');
        }

        if ($this->appUserService->isGuest() && !$this->conf['comments_forall']) {
            throw new AccessDeniedException('Guests are not allowed to post comments.');
        }

        [$image, $user] = $this->visibleImageFinder->find($uriVariables['imageId'] ?? null);

        // comments can be closed album by album: at least one album the user can see must accept them
        $albums = $this->albumRepository->findRelative((int) $image->getId(), $user->getUserInfos()->getForbiddenAlbums());
        if (array_filter($albums, fn (Album $album): bool => (bool) $album->isCommentable()) === []) {
            throw new AccessDeniedException('Comments are closed for this image.');
        }

        $request = $context['request'] ?? null;

        try {
            $comment = $this->commentMapper->submitComment(
                $image,
                $data->content,
                $data->author,
                $data->email,
                $data->websiteUrl,
                $request instanceof Request ? $request->getClientIp() : null,
            );
        } catch (CommentRejectedException $e) {
            throw new ValidationException(new ConstraintViolationList(array_map(fn (string $reason): ConstraintViolation => new ConstraintViolation($reason, null, [], $data, '', null), $e->getReasons())));
        }

        return Comment::fromEntity($comment);
    }
}
