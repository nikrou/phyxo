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

namespace App\Events;

use Symfony\Contracts\EventDispatcher\Event;

/**
 * Dispatched by the Twig function template_zone() under the name returned by eventName(), so that a listener is
 * called only for the zones it subscribes to. The theme lays out the contents in its own markup (a row of a table, a
 * card...) and outputs their HTML as is: a listener escapes what comes from users, for example by rendering a Twig
 * template.
 */
class TemplateZoneEvent extends Event
{
    // the zones of treflez, that the other themes should offer too (themes/README.md); a theme can add its own
    public const string PICTURE_INFO = 'picture_info';
    public const string THUMBNAILS_BEFORE = 'thumbnails_before';
    public const string THUMBNAILS_AFTER = 'thumbnails_after';

    private const string EVENT_NAME_PREFIX = 'phyxo.template_zone.';

    /** @var list<array{title: string, html: string}> */
    private array $contents = [];

    /**
     * @param array<string, mixed> $context
     */
    public function __construct(private readonly string $zone, private readonly array $context = [])
    {
    }

    public static function eventName(string $zone): string
    {
        return self::EVENT_NAME_PREFIX . $zone;
    }

    public function getZone(): string
    {
        return $this->zone;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }

    public function addContent(string $html, string $title = ''): void
    {
        $this->contents[] = ['title' => $title, 'html' => $html];
    }

    /**
     * @return list<array{title: string, html: string}>
     */
    public function getContents(): array
    {
        return $this->contents;
    }
}
