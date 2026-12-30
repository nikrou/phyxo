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

use InvalidArgumentException;
use Phyxo\Conf;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Component\Validator\Constraints\Url;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * The host of a request is chosen by the visitor: a link sent to somebody else must use the address chosen by the webmaster.
 */
class GalleryUrlGenerator
{
    private const string UNCONFIGURED_URI = 'http://localhost';
    private const string CONF_KEY = 'gallery_address';

    public function __construct(
        private readonly RouterInterface $router,
        private Conf $conf,
        private readonly ValidatorInterface $validator,
        #[Autowire(env: 'DEFAULT_URI')]
        private readonly string $defaultUri,
    ) {
    }

    public function isDefinedByEnvironment(): bool
    {
        return $this->defaultUri !== self::UNCONFIGURED_URI;
    }

    public function getAddress(): ?string
    {
        if ($this->isDefinedByEnvironment()) {
            return $this->defaultUri;
        }

        $address = $this->conf[self::CONF_KEY];

        return is_string($address) && $address !== '' ? $address : null;
    }

    /**
     * @throws InvalidArgumentException
     */
    public function saveAddress(string $address): void
    {
        $address = rtrim(trim($address), '/');
        $hasOnlyHostAndPath = array_diff(array_keys(parse_url($address) ?: []), ['scheme', 'host', 'port', 'path']) === [];

        if ($address === '' || !$hasOnlyHostAndPath || count($this->validator->validate($address, new Url(protocols: ['http', 'https'], requireTld: false))) > 0) {
            throw new InvalidArgumentException('The address of the gallery is not valid.');
        }

        $this->conf->addOrUpdateParam(self::CONF_KEY, $address);
    }

    /**
     * @param array<string, int|string> $parameters
     */
    public function generate(string $route, array $parameters = []): string
    {
        $address = $this->getAddress();
        if ($address === null) {
            return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $requestContext = $this->router->getContext();
        $this->router->setContext(RequestContext::fromUri($address));

        try {
            return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } finally {
            $this->router->setContext($requestContext);
        }
    }
}
