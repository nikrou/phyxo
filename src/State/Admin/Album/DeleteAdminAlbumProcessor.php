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

namespace App\State\Admin\Album;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminAlbum;
use App\Enum\AlbumImageDeletionMode;
use App\Services\AlbumRemover;
use App\State\QueryFilters;
use Override;

/**
 * @implements ProcessorInterface<AdminAlbum, null>
 */
final readonly class DeleteAdminAlbumProcessor implements ProcessorInterface
{
    public function __construct(private AlbumRemover $albumRemover)
    {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $mode = QueryFilters::fromContext($context)->getString('imageDeletion', array_map(static fn (AlbumImageDeletionMode $mode): string => $mode->value, AlbumImageDeletionMode::cases()));
        $this->albumRemover->delete([$data->id], $mode === null ? AlbumImageDeletionMode::DELETE_ORPHANS : AlbumImageDeletionMode::from($mode));

        return null;
    }
}
