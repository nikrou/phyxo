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
use App\Services\UploadChunkBuffer;
use Doctrine\ORM\EntityManagerInterface;
use LogicException;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * Multipart upload: "file", "albumIds[]", and optional "name", "level" and "fileName". A file larger than the
 * upload limits of PHP is sent in several requests with "uploadId", "chunk" and "chunks": each request but the
 * last one gets 202 and no content.
 *
 * @implements ProcessorInterface<mixed, AdminImage|Response>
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
        private UploadChunkBuffer $uploadChunkBuffer,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): AdminImage|Response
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
        $fileName = trim($request->request->getString('fileName'));
        if ($fileName === '') {
            $fileName = $file->getClientOriginalName();
        }

        $path = $file->getPathname();
        $uploadId = null;
        if ($request->request->has('chunks')) {
            $uploadId = $request->request->getString('uploadId');

            try {
                $path = $this->uploadChunkBuffer->append((int) $user->getId(), $uploadId, $request->request->getInt('chunk', -1), $request->request->getInt('chunks'), $file->getPathname());
            } catch (InvalidUploadException $e) {
                throw self::invalid('chunk', $e->getMessage());
            }

            if ($path === null) {
                return new Response(null, Response::HTTP_ACCEPTED);
            }
        }

        try {
            $image = $this->imageUploader->add($path, $fileName, $user, $albumIds, $level);
        } catch (InvalidUploadException $e) {
            throw self::invalid('file', $e->getMessage());
        } finally {
            if ($uploadId !== null) {
                $this->uploadChunkBuffer->remove((int) $user->getId(), $uploadId);
            }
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
