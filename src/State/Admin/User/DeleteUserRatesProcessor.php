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

namespace App\State\Admin\User;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\UserRates;
use App\DataMapper\RateMapper;
use App\State\QueryFilters;
use Override;

/**
 * @implements ProcessorInterface<UserRates, null>
 */
final readonly class DeleteUserRatesProcessor implements ProcessorInterface
{
    public function __construct(private RateMapper $rateMapper)
    {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        $filters = QueryFilters::fromContext($context);
        $this->rateMapper->deleteRates($data->userId, $filters->getString('anonymousId'), $filters->getInt('image'));

        return null;
    }
}
