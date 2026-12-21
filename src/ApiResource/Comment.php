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

namespace App\ApiResource;

use ApiPlatform\Metadata\ApiProperty;
use ApiPlatform\Metadata\ApiResource;
use ApiPlatform\Metadata\Delete;
use ApiPlatform\Metadata\Get;
use ApiPlatform\Metadata\GetCollection;
use ApiPlatform\Metadata\Link;
use ApiPlatform\Metadata\Patch;
use ApiPlatform\Metadata\Post;
use ApiPlatform\OpenApi\Model\Operation as OpenApiOperation;
use App\ApiResource\Input\CreateCommentInput;
use App\ApiResource\Input\UpdateCommentInput;
use App\Entity\Comment as CommentEntity;
use App\State\Comment\CommentModerationProcessor;
use App\State\Comment\CommentProvider;
use App\State\Comment\CreateCommentProcessor;
use DateTimeInterface;
use LogicException;

#[ApiResource(
    shortName: 'Comment',
    description: 'Comments on images. Only validated comments are listed, except for administrators.',
    operations: [
        new GetCollection(
            uriTemplate: '/images/{imageId}/comments',
            uriVariables: ['imageId' => new Link(fromClass: Image::class)],
            requirements: ['imageId' => '\d+'],
            openapi: new OpenApiOperation(summary: 'List the comments on an image', description: 'Lists the comments on an image, oldest first.'),
            paginationItemsPerPage: 20,
            paginationMaximumItemsPerPage: 100,
            paginationClientItemsPerPage: true,
        ),
        new Get(
            uriTemplate: '/comments/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Get a comment'),
        ),
        new Patch(
            uriTemplate: '/comments/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Edit a comment', description: 'Edits a comment (its author, when the gallery allows it, or an administrator), or validates it (administrators).'),
            input: UpdateCommentInput::class,
            processor: CommentModerationProcessor::class,
        ),
        new Delete(
            uriTemplate: '/comments/{id}',
            requirements: ['id' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Delete a comment', description: 'Deletes a comment (its author, when the gallery allows it, or an administrator).'),
            processor: CommentModerationProcessor::class,
        ),
        new Post(
            uriTemplate: '/images/{imageId}/comments',
            uriVariables: ['imageId' => new Link(fromClass: Image::class)],
            requirements: ['imageId' => '\d+'],
            openapi: new OpenApiOperation(summary: 'Post a comment', description: 'Posts a comment on an image. Depending on the gallery settings, the comment may need to be validated by an administrator before being listed.'),
            input: CreateCommentInput::class,
            read: false,
            processor: CreateCommentProcessor::class,
        ),
    ],
    provider: CommentProvider::class,
)]
final class Comment
{
    public function __construct(
        #[ApiProperty(identifier: true)]
        public int $id,
        public int $imageId,
        public ?string $author,
        public ?string $content,
        public DateTimeInterface $date,
        public ?string $websiteUrl,
        #[ApiProperty(description: 'False while the comment waits for validation by an administrator.')]
        public bool $validated,
    ) {
    }

    public static function fromEntity(CommentEntity $comment): self
    {
        return new self(
            (int) $comment->getId(),
            (int) $comment->getImage()?->getId(),
            $comment->getAuthor(),
            $comment->getContent(),
            $comment->getDate() ?? throw new LogicException('A comment always has a date.'),
            in_array($comment->getWebsiteUrl(), [null, ''], true) ? null : $comment->getWebsiteUrl(),
            (bool) $comment->isValidated(),
        );
    }
}
