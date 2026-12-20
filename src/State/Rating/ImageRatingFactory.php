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

namespace App\State\Rating;

use App\ApiResource\ImageRating;
use App\Entity\Image;
use App\Entity\Rate;
use App\Repository\RateRepository;
use App\Security\AppUserService;
use Phyxo\Conf;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final readonly class ImageRatingFactory
{
    public function __construct(
        private RateRepository $rateRepository,
        private AppUserService $appUserService,
        private Conf $conf,
    ) {
    }

    public function assertRatingEnabled(): void
    {
        if (!$this->conf['rate']) {
            throw new NotFoundHttpException('Rating is disabled.');
        }
    }

    public function canRate(): bool
    {
        return !$this->appUserService->isGuest() || (bool) $this->conf['rate_anonymous'];
    }

    /**
     * @return list<int>
     */
    public function getAllowedRates(): array
    {
        $rates = $this->conf['rate_items'];

        return is_array($rates) ? array_values(array_map(intval(...), array_filter($rates, is_numeric(...)))) : [];
    }

    /**
     * Guests all share the guest user: their rates are told apart by their address.
     *
     * @param array<string, mixed> $context
     */
    public function getAnonymousId(array $context): string
    {
        $request = $context['request'] ?? null;

        return $request instanceof Request ? (string) $request->getClientIp() : '';
    }

    /**
     * @param array<string, mixed> $context
     *                                      $score is freshly computed: the image entity may hold a stale one
     */
    public function create(Image $image, array $context, ?float $score = null): ImageRating
    {
        $imageId = (int) $image->getId();
        $summary = $this->rateRepository->calculateRateSummary($imageId);
        $count = (int) $summary['count'];

        $criteria = ['user' => $this->appUserService->getUser()?->getId(), 'image' => $imageId];
        if ($this->appUserService->isGuest()) {
            $criteria['anonymous_id'] = $this->getAnonymousId($context);
        }

        $rate = $count > 0 ? $this->rateRepository->findOneBy($criteria) : null;

        return new ImageRating(
            $imageId,
            $score ?? $image->getRatingScore(),
            $count > 0 ? round((float) $summary['average'], 2) : null,
            $count,
            $rate instanceof Rate ? $rate->getRate() : null,
            $this->getAllowedRates(),
        );
    }
}
