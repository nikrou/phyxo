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

namespace App\State\Admin\Derivative;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use ApiPlatform\Validator\Exception\ValidationException;
use App\ApiResource\Admin\MissingDerivative;
use App\Repository\ImageRepository;
use App\State\QueryFilters;
use Override;
use Phyxo\Image\DerivativeImage;
use Phyxo\Image\ImageStandardParams;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Validator\ConstraintViolation;
use Symfony\Component\Validator\ConstraintViolationList;

/**
 * @implements ProviderInterface<MissingDerivative>
 */
final readonly class MissingDerivativeProvider implements ProviderInterface
{
    private const int MAX_IMAGES = 500;

    public function __construct(
        private ImageRepository $imageRepository,
        private ImageStandardParams $imageStandardParams,
        private UrlGeneratorInterface $urlGenerator,
        private string $mediaCacheDir,
    ) {
    }

    /**
     * @return list<MissingDerivative>
     */
    #[Override]
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array
    {
        $filters = QueryFilters::fromContext($context);

        $ids = [];
        foreach (explode(',', (string) $filters->getString('images')) as $id) {
            if (!ctype_digit(trim($id))) {
                throw self::invalid('images', 'Image ids must be comma separated integers.');
            }

            $ids[] = (int) trim($id);
        }

        $ids = array_values(array_unique($ids));
        if (count($ids) > self::MAX_IMAGES) {
            throw self::invalid('images', sprintf('At most %d images at once.', self::MAX_IMAGES));
        }

        $definedTypes = $this->imageStandardParams->getDefinedTypeMap();
        $types = array_keys($definedTypes);
        if (($requested = $filters->getString('types')) !== null) {
            $types = array_values(array_filter(array_map(trim(...), explode(',', $requested)), static fn (string $type): bool => $type !== ''));
            if ($types === [] || array_diff($types, array_keys($definedTypes)) !== []) {
                throw self::invalid('types', sprintf('Sizes must be among: %s.', implode(', ', array_keys($definedTypes))));
            }
        }

        $missing = [];
        foreach ($this->imageRepository->findBy(['id' => $ids], ['id' => 'ASC']) as $image) {
            foreach ($types as $type) {
                $derivative = new DerivativeImage($image, $definedTypes[$type], $this->imageStandardParams);
                $basename = $derivative->getPathBasename();
                $cached = sprintf('%s/%s-%s.%s', $this->mediaCacheDir, $basename, $derivative->getUrlType(), $derivative->getExtension());
                if (is_file($cached)) {
                    continue;
                }

                $missing[] = new MissingDerivative(
                    sprintf('%d-%s', (int) $image->getId(), $type),
                    (int) $image->getId(),
                    (string) $type,
                    $this->urlGenerator->generate(
                        'admin_media',
                        ['path' => $basename, 'derivative' => $derivative->getUrlType(), 'image_extension' => $derivative->getExtension()],
                        UrlGeneratorInterface::ABSOLUTE_URL
                    ),
                );
            }
        }

        return $missing;
    }

    private static function invalid(string $property, string $message): ValidationException
    {
        return new ValidationException(new ConstraintViolationList([new ConstraintViolation($message, null, [], null, $property, null)]));
    }
}
