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

namespace App\DataMapper;

use App\Entity\Rate;
use App\Repository\RateRepository;
use App\Security\AppUserService;
use DateTime;
use Phyxo\Conf;

class RateMapper
{
    public function __construct(
        private Conf $conf,
        private readonly UserMapper $userMapper,
        private readonly ImageMapper $imageMapper,
        private readonly RateRepository $rateRepository,
        private readonly AppUserService $appUserService,
    ) {
    }

    public function getRepository(): RateRepository
    {
        return $this->rateRepository;
    }

    /**
     * The score is null when rating is disabled or the note is not allowed.
     *
     * @return array{score: ?float, average: ?float, count: int}
     */
    public function ratePicture(int $image_id, int $note, string $anonymous_id, string $save_anonymous_id = ''): array
    {
        if (!$this->conf['rate'] || !in_array($note, $this->conf['rate_items'], true)) {
            return ['score' => null, 'average' => null, 'count' => 0];
        }

        $user_anonymous = $this->appUserService->isGuest();

        if ($user_anonymous && $anonymous_id !== $save_anonymous_id) {
            // client has changed his IP address or he's trying to fool us
            $rate = $this->getRepository()->findOneBy([
                'user' => $this->userMapper->getUser()->getId(),
                'image' => $image_id,
                'anonymous_id' => $anonymous_id,
            ]);
            if (!is_null($rate)) {
                $this->getRepository()->delete($rate);
            }

            $this->getRepository()->updateAnonymousIdField($anonymous_id, $this->userMapper->getUser()->getId(), $save_anonymous_id);
        }

        $this->getRepository()->deleteImageRateForUser($this->userMapper->getUser()->getId(), $image_id, $user_anonymous ? $anonymous_id : null);
        $image = $this->imageMapper->getRepository()->find($image_id);
        $rate = new Rate();
        $rate->setUser($this->userMapper->getUser());
        $rate->setImage($image);
        $rate->setAnonymousId($anonymous_id);
        $rate->setDate(new DateTime());
        $rate->setRate($note);

        $this->getRepository()->addOrUpdateRate($rate);

        return $this->updateRatingScore($image_id);
    }

    /**
     * Guests share the same user: $anonymous_id tells them apart.
     *
     * @return array{score: ?float, average: ?float, count: int}
     */
    public function deleteUserRate(int $image_id, string $anonymous_id): array
    {
        $this->getRepository()->deleteImageRateForUser(
            $this->userMapper->getUser()->getId(),
            $image_id,
            $this->appUserService->isGuest() ? $anonymous_id : null
        );

        $result = $this->updateRatingScore($image_id);
        if (is_null($result['score'])) {
            // last rate removed: updateRatingScore() only updates images that still have rates
            $this->imageMapper->getRepository()->updateRatingScore($image_id, null);
        }

        return $result;
    }

    /**
     * $anonymous_id: only the rates of that guest.
     */
    public function deleteRates(int $user_id, ?string $anonymous_id = null, ?int $image_id = null): int
    {
        $image_ids = $this->getRepository()->findImageIdsRatedBy($user_id, $anonymous_id, $image_id);
        $deleted = $this->getRepository()->deleteWithConditions($user_id, $anonymous_id, $image_id);
        if ($deleted === 0) {
            return 0;
        }

        $this->updateRatingScore();
        foreach ($image_ids as $id) {
            // updateRatingScore() only updates images that still have rates
            if ($this->getRepository()->count(['image' => $id]) === 0) {
                $this->imageMapper->getRepository()->updateRatingScore($id, null);
            }
        }

        return $deleted;
    }

    /**
     * Update images.rating_score field.
     * We use a bayesian average (http://en.wikipedia.org/wiki/Bayesian_average) with
     *  C = average number of rates per item
     *  m = global average rate (all rates).
     *
     * @param ?int $element_id if null applies to all
     *
     * @return array{score: ?float, average: ?float, count: int} values are null if $element_id is not rated
     */
    public function updateRatingScore(?int $element_id = null): array
    {
        $all_rates_count = 0;
        $all_rates_avg = 0;
        $item_ratecount_avg = 0;
        $by_item = [];

        foreach ($this->getRepository()->calculateRateByImage() as $rate) {
            $all_rates_count += $rate['rcount'];
            $all_rates_avg += $rate['rsum'];
            $by_item[$rate['image']] = $rate;
        }

        if ($all_rates_count > 0) {
            $all_rates_avg /= $all_rates_count;
            $item_ratecount_avg = $all_rates_count / count($by_item);
        }

        foreach ($by_item as $id => $rate_summary) {
            $score = ($item_ratecount_avg * $all_rates_avg + $rate_summary['rsum']) / ($item_ratecount_avg + $rate_summary['rcount']);
            $score = round($score, 2);
            if ($id === $element_id) {
                $return = [
                    'score' => $score,
                    'average' => round($rate_summary['rsum'] / $rate_summary['rcount'], 2),
                    'count' => $rate_summary['rcount'],
                ];
            }

            $this->imageMapper->getRepository()->updateRatingScore($id, $score);
        }

        return $return ?? ['score' => null, 'average' => null, 'count' => 0];
    }
}
