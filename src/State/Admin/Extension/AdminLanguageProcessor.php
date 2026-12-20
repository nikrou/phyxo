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

use ApiPlatform\Metadata\DeleteOperationInterface;
use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProcessorInterface;
use App\ApiResource\Admin\AdminLanguage;
use App\ApiResource\Input\Admin\LanguageInput;
use App\State\Violation;
use Override;
use Phyxo\Language\LanguageActionException;
use Phyxo\Language\Languages;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * @implements ProcessorInterface<LanguageInput|AdminLanguage, AdminLanguage|null>
 */
final readonly class AdminLanguageProcessor implements ProcessorInterface
{
    public function __construct(
        private Languages $languages,
        private AdminLanguageProvider $provider,
    ) {
    }

    #[Override]
    public function process(mixed $data, Operation $operation, array $uriVariables = [], array $context = []): ?AdminLanguage
    {
        $id = $uriVariables['id'] ?? null;
        $language = is_string($id) ? ($this->provider->findAll()[$id] ?? null) : null;
        if (!$language instanceof AdminLanguage) {
            throw new NotFoundHttpException('Language not found.');
        }

        if ($operation instanceof DeleteOperationInterface) {
            $this->perform('delete', $language->id, 'id');

            return null;
        }

        if (!$data instanceof LanguageInput) {
            return $language;
        }

        if ($data->active !== null && $data->active !== $language->active) {
            $this->perform($data->active ? 'activate' : 'deactivate', $language->id, 'active');
        }

        if ($data->isDefault === true && !$language->isDefault) {
            $this->perform('set_default', $language->id, 'isDefault');
        }

        return $this->provider->findAll()[$language->id] ?? null;
    }

    private function perform(string $action, string $id, string $property): void
    {
        try {
            $this->languages->performAction($action, $id);
        } catch (LanguageActionException $exception) {
            throw Violation::of($property, $exception->getMessage());
        }
    }
}
