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

namespace App\State\Admin\Image;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Admin\AdminImage;
use App\Entity\User;
use App\Enum\UserPrivacyLevelType;
use App\Exception\InvalidUploadException;
use App\Repository\AlbumRepository;
use App\Repository\ImageRepository;
use App\Services\ImageUploader;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Multipart upload: "file", "albumIds[]", and optional "name" and "level".
 *
 * @implements ProcessorInterface<mixed, AdminImage>
 */
final readonly class UploadAdminImageProcessor implements ProcessorInterface
{
    public function __construct(
        private ImageUploader $imageUploader,
        private AlbumRepository $albumRepository,
        private ImageRepository $imageRepository,
        private AdminImageFactory $adminImageFactory,
        private EntityManagerInterface $entityManager,
        private Security $security,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminImage
    {
        $request = $context['request'] ?? null;
        $user = $this->security->getUser();
        if (!$request instanceof Request || !$user instanceof User) {
            throw new LogicException('An upload needs a request from an authenticated administrator.');
        }

        $file = $request->files->get('file');
        if (!$file instanceof UploadedFile) {
            throw self::invalid('file', 'A file must be sent in the "file" field.');
        }

        if (!$file->isValid()) {
            throw self::invalid('file', $file->getErrorMessage());
        }

        $albumIds = [];
        foreach ($request->request->all('albumIds') as $albumId) {
            if (!is_numeric($albumId) || (int) $albumId < 1) {
                throw self::invalid('albumIds', 'Album ids must be positive integers.');
            }

            $albumIds[] = (int) $albumId;
        }

        $albumIds = array_values(array_unique($albumIds));
        if ($albumIds === []) {
            throw self::invalid('albumIds', 'An image must be added to at least one album.');
        }

        if (count($this->albumRepository->findBy(['id' => $albumIds])) !== count($albumIds)) {
            throw self::invalid('albumIds', 'Some of these albums do not exist.');
        }

        $level = null;
        if ($request->request->has('level')) {
            $level = UserPrivacyLevelType::tryFrom($request->request->getInt('level', -1));
            if ($level === null) {
                throw self::invalid('level', 'The level must be one of 0, 1, 2, 4, 8.');
            }
        }

        $name = trim($request->request->getString('name'));

        try {
            $image = $this->imageUploader->add($file->getPathname(), $file->getClientOriginalName(), $user, $albumIds, $level);
        } catch (InvalidUploadException $e) {
            throw self::invalid('file', $e->getMessage());
        }

        if ($name !== '') {
            $image->setName($name);
            $this->imageRepository->addOrUpdateImage($image);
        }

        // links to albums are added from the albums side
        $this->entityManager->refresh($image);

        return $this->adminImageFactory->create($image);
    }

    private static function invalid(string $property, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, $property, null)]));
    }
}
