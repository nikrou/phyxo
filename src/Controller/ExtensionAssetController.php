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
    /**
     * Only these files are public: an extension also holds PHP sources, templates and configuration files.
     */
    private const array PUBLIC_FILE_EXTENSIONS = [
        'css', 'js', 'mjs', 'map',
        'avif', 'gif', 'ico', 'jpeg', 'jpg', 'png', 'svg', 'webp',
        'eot', 'otf', 'ttf', 'woff', 'woff2',
        'mp3', 'mp4', 'ogg', 'vtt', 'webm',
    ];

    public function __construct(private readonly MimeTypeGuesserInterface $mimeTypes)
    {
    }

    #[Route('/asset/plugin/{id}/{path}', name: 'plugin_asset', requirements: ['id' => '[^/]*', 'path' => '.+'])]
    public function pluginAsset(string $id, string $path, string $pluginsDir): Response
    {
        return $this->sendExtensionAsset($pluginsDir, $id, $path);
    }

    #[Route('/asset/theme/{id}/{path}', name: 'theme_asset', requirements: ['id' => '[^/]*', 'path' => '.+'])]
    public function themeAsset(string $id, string $path, string $themesDir): Response
    {
        return $this->sendExtensionAsset($themesDir, $id, $path);
    }

    private function sendExtensionAsset(string $extensionsDir, string $id, string $path): Response
    {
        $assetPath = sprintf('%s/%s/%s', $extensionsDir, $id, $path);

        if (in_array($id, ['', '.', '..'], true) || !$this->isPublicFile($assetPath) || !$this->isInDirectory($assetPath, $extensionsDir . '/' . $id)) {
            throw new NotFoundHttpException(sprintf('Asset "%s" not found', $path));
        }

        return $this->sendFile($assetPath);
    }

    private function isPublicFile(string $path): bool
    {
        return is_file($path) && in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::PUBLIC_FILE_EXTENSIONS, true);
    }

    private function isInDirectory(string $path, string $directory): bool
    {
        $realPath = realpath($path);
        $realDirectory = realpath($directory);
        if ($realPath === false || $realDirectory === false) {
            return false;
        }

        return str_starts_with($realPath, $realDirectory . DIRECTORY_SEPARATOR);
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
