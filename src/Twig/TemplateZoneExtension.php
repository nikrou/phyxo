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

namespace App\Twig;

use App\Events\TemplateZoneEvent;
use Override;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

class TemplateZoneExtension extends AbstractExtension
{
    public function __construct(private readonly EventDispatcherInterface $eventDispatcher)
    {
    }

    #[Override]
    public function getFunctions(): array
    {
        return [
            new TwigFunction('template_zone', $this->getZoneContents(...)),
        ];
    }

    /**
     * @param array<string, mixed> $context
     *
     * @return list<array{title: string, html: string}>
     */
    public function getZoneContents(string $zone, array $context = []): array
    {
        $event = new TemplateZoneEvent($zone, $context);
        $this->eventDispatcher->dispatch($event, TemplateZoneEvent::eventName($zone));

        return $event->getContents();
    }
}
