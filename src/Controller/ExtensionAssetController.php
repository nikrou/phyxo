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

namespace App\Controller;

use DateTime;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Symfony\Component\Mime\MimeTypeGuesserInterface;
use Symfony\Component\Routing\Attribute\Route;

class ExtensionAssetController extends AbstractController
{
    public function __construct(private readonly MimeTypeGuesserInterface $mimeTypes)
    {
    }

    #[Route('/asset/plugin/{id}/{path}', name: 'plugin_asset', requirements: ['id' => '[^/]*', 'path' => '.+'])]
    public function pluginAsset(string $id, string $path, string $pluginsDir): Response
    {
        $asset_path = sprintf('%s/%s/%s', $pluginsDir, $id, $path);

        if (!$this->isAssetInRightDirectory($asset_path, $pluginsDir . DIRECTORY_SEPARATOR . $id)) {
            throw new NotFoundHttpException(sprintf('Asset "%s" not found"', $path));
        }

        return $this->sendFile($asset_path);
    }

    #[Route('/asset/theme/{id}/{path}', name: 'theme_asset', requirements: ['id' => '[^/]*', 'path' => '.+'])]
    public function themeAsset(string $id, string $path, string $themesDir): Response
    {
        $asset_path = sprintf('%s/%s/%s', $themesDir, $id, $path);

        if (!$this->isAssetInRightDirectory($asset_path, $themesDir . DIRECTORY_SEPARATOR . $id)) {
            throw new NotFoundHttpException(sprintf('Asset "%s" not found"', $path));
        }

        return $this->sendFile($asset_path);
    }

    protected function isAssetInRightDirectory(string $path, string $assetDirectory): bool
    {
        $realPath = realpath($path);
        $realAssetDirectory = realpath($assetDirectory);
        if ($realPath === false || $realAssetDirectory === false) {
            return false;
        }

        return str_starts_with($realPath, $realAssetDirectory);
    }

    protected function sendFile(string $path): Response
    {
        if (!is_readable($path)) {
            throw new NotFoundHttpException(sprintf('Asset "%s" not found"', $path));
        }

        $response = new StreamedResponse();
        $response->setCallback(function () use ($path): void {
            readfile($path);
        });
        $response->setEtag((string) md5_file($path));
        $response->setLastModified(new DateTime()->setTimestamp((int) filemtime($path)));
        $response->setMaxAge(3600); // @TODO : read from conf
        $response->setPublic();

        $response->headers->set('Content-Type', $this->mimeTypes->guessMimeType($path));
        $response->send();

        return $response;
    }
}
