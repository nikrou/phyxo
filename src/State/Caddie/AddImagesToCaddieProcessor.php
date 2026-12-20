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

namespace App\State\Caddie;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\AddImagesToCaddieInput;
use App\Entity\Caddie;
use App\Entity\User;
use App\Repository\CaddieRepository;
use App\Repository\ImageRepository;
use Override;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;

/**
 * @implements ProcessorInterface<AddImagesToCaddieInput, null>
 */
final readonly class AddImagesToCaddieProcessor implements ProcessorInterface
{
    public function __construct(
        private Security $security,
        private CaddieRepository $caddieRepository,
        private ImageRepository $imageRepository,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $user = $this->security->getUser();
        if (!$user instanceof User) {
            throw new AccessDeniedException();
        }

        // administrators select any image, even one without an album
        foreach ($this->imageRepository->findBy(['id' => $data->imageIds]) as $image) {
            $caddie = new Caddie();
            $caddie->setImage($image);
            $caddie->setUser($user);
            $this->caddieRepository->addOrUpdateCaddie($caddie);
        }

        return null;
    }
}
