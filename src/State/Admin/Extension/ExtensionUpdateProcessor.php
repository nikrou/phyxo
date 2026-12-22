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

namespace App\State\Admin\Extension;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Input\Admin\ExtensionUpdateInput;
use App\Enum\ExtensionCategory;
use App\EventSubscriber\ClearCacheAfterCodeChangeSubscriber;
use App\State\Violation;
use App\Update\ExtensionCatalog;
use App\Update\ExtensionInstaller;
use App\Update\UpdateException;
use Override;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * @implements ProcessorInterface<ExtensionUpdateInput, null>
 */
final readonly class ExtensionUpdateProcessor implements ProcessorInterface
{
    public function __construct(
        private ExtensionCatalog $catalog,
        private ExtensionInstaller $installer,
        private RequestStack $requestStack,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): null
    {
        try {
            $update = $this->catalog->findUpdate(ExtensionCategory::from($data->type), $data->extensionId);
            if ($update === null) {
                throw Violation::of('extensionId', sprintf('No update is available for %s.', $data->extensionId));
            }

            // the container must be built again, even if the update fails: it may have replaced files
            $this->requestStack->getMainRequest()?->attributes->set(ClearCacheAfterCodeChangeSubscriber::CLEAR_CACHE_ATTRIBUTE, true);
            $this->installer->update($update);
        } catch (UpdateException|IOExceptionInterface $exception) {
            throw new HttpException(Response::HTTP_BAD_GATEWAY, $exception->getMessage(), $exception);
        }

        return null;
    }
}
