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

namespace App\State\Admin\Tag;

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Admin\AdminTag;
use App\ApiResource\Input\Admin\TagInput;
use App\DataMapper\TagMapper;
use App\Entity\Tag;
use App\Repository\ImageTagRepository;
use DateTime;
use Override;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProcessorInterface<TagInput|AdminTag, AdminTag|null>
 */
final readonly class AdminTagProcessor implements ProcessorInterface
{
    public function __construct(
        private TagMapper $tagMapper,
        private ImageTagRepository $imageTagRepository,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminTag
    {
        $id = $uriVariables['id'] ?? null;

        if ($operation instanceof DeleteOperationInterface) {
            if ($data instanceof AdminTag) {
                $this->tagMapper->deleteTags([$data->id]);
            }

            return null;
        }

        if (!$data instanceof TagInput) {
            return null;
        }

        $tag = new Tag();
        if ($id !== null) {
            $tag = is_int($id) ? $this->tagMapper->getRepository()->find($id) : null;
            if (!$tag instanceof Tag) {
                throw new NotFoundHttpException('Tag not found.');
            }
        }

        $name = trim($data->name);
        foreach ($this->tagMapper->getRepository()->findByNamesOrUrlNames([$name], [$name]) as $existing) {
            if ($id === null || $existing->getId() !== $id) {
                throw new ValidationException(new ConstraintViolationList([new ConstraintViolation('A tag with this name already exists.', null, [], $data, 'name', $name)]));
            }
        }

        $tag->setName($name);
        $tag->setUrlName($name);
        $tag->setLastModified(new DateTime());
        $this->tagMapper->getRepository()->addOrUpdateTag($tag);
        $this->tagMapper->invalidateUserCacheNbTags();

        return AdminTagProvider::create($tag, $this->imageTagRepository->countValidatedImagesByTag());
    }
}
