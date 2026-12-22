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

namespace App\Services;

use App\Model\AssetModel;
use Override;
use Symfony\Contracts\Service\ResetInterface;

/**
 * An asset added twice (by two zones of the same page, for example) is output once.
 */
class AssetsManager implements ResetInterface
{
    /** @var array<string, AssetModel> */
    private array $stylesheets = [];

    /** @var array<string, AssetModel> */
    private array $scripts = [];

    private int $stylesheetsInHead = 0;

    public function addStylesheet(string $extension_type, string $extension_id, string $path): void
    {
        $this->stylesheets[self::key($extension_type, $extension_id, $path)] ??= new AssetModel(id: $extension_id, type: $extension_type, path: $path);
    }

    /**
     * @return AssetModel[]
     */
    public function getStylesheets(): array
    {
        return array_values($this->stylesheets);
    }

    /**
     * The head of the page is rendered before its content, where a zone can add a stylesheet: the stylesheets added
     * after the head are output at the bottom of the page.
     *
     * @return AssetModel[]
     */
    public function getStylesheetsForHead(): array
    {
        $this->stylesheetsInHead = count($this->stylesheets);

        return array_values($this->stylesheets);
    }

    /**
     * @return AssetModel[]
     */
    public function getStylesheetsAddedAfterHead(): array
    {
        return array_slice(array_values($this->stylesheets), $this->stylesheetsInHead);
    }

    public function addScript(string $extension_type, string $extension_id, string $path): void
    {
        $this->scripts[self::key($extension_type, $extension_id, $path)] ??= new AssetModel(id: $extension_id, type: $extension_type, path: $path);
    }

    /**
     * @return AssetModel[]
     */
    public function getScripts(): array
    {
        return array_values($this->scripts);
    }

    private static function key(string $extension_type, string $extension_id, string $path): string
    {
        return $extension_type . '/' . $extension_id . '/' . $path;
    }

    #[Override]
    public function reset(): void
    {
        $this->stylesheets = [];
        $this->scripts = [];
        $this->stylesheetsInHead = 0;
    }
}
