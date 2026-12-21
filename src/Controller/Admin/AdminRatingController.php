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

namespace App\Controller\Admin;

use App\DataMapper\ImageMapper;
use App\DataMapper\UserMapper;
use App\Entity\Image;
use App\Enum\ImageSizeType;
use App\Enum\UserStatusType;
use App\Repository\RateRepository;
use App\Repository\UserRepository;
use DateTimeInterface;
use Phyxo\Conf;
use Phyxo\Image\DerivativeImage;
use Phyxo\Image\DerivativeParams;
use Phyxo\Image\ImageStandardParams;
use Phyxo\TabSheet\TabSheet;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminRatingController extends AbstractController
{
    private TranslatorInterface $translator;

    protected function setTabsheet(string $section = 'photos'): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('photos', $this->translator->trans('Photos', [], 'admin'), $this->generateUrl('admin_rating'));
        $tabsheet->add('users', $this->translator->trans('Users', [], 'admin'), $this->generateUrl('admin_rating_users'));
        $tabsheet->select($section);

        return $tabsheet;
    }

    #[Route('/admin/rating/{start}', name: 'admin_rating', defaults: ['start' => 0], requirements: ['start' => '\d+'])]
    public function photos(
        Request $request,
        TranslatorInterface $translator,
        UserMapper $userMapper,
        UserRepository $userRepository,
        RateRepository $rateRepository,
        int $start = 0,
    ): Response {
        $tpl_params = [];
        $this->translator = $translator;

        $navbar_params = [];
        $elements_per_page = 10;
        if ($request->query->get('display') && is_numeric($request->query->get('display'))) {
            $elements_per_page = (int) $request->query->get('display');
            $navbar_params['display'] = $elements_per_page;
        }

        $order_by_index = 0;
        if ($request->query->get('order_by') && is_numeric($request->query->get('order_by'))) {
            $order_by_index = $request->query->get('order_by');
            $navbar_params['order_by'] = $order_by_index;
        }

        $operator_user_filter = null;
        $guest_id = 0;
        if ($request->query->get('users')) {
            $guest_id = $userMapper->getDefaultUser()->getId();

            if ($request->query->get('users') === 'user') {
                $operator_user_filter = '!=';
            } elseif ($request->query->get('users') === 'guest') {
                $operator_user_filter = '=';
            }

            $navbar_params['users'] = $request->query->get('users');
        }

        $users = [];
        foreach ($userRepository->findAll() as $user) {
            $users[$user->getId()] = $user->getUsername();
        }

        $nb_images = $rateRepository->countImagesRatedForUser($guest_id, $operator_user_filter);

        $tpl_params['F_ACTION'] = $this->generateUrl('admin_rating', ['start' => $start]);
        $tpl_params['DISPLAY'] = $elements_per_page;
        $tpl_params['NB_ELEMENTS'] = $nb_images;

        $available_order_by = [
            [$translator->trans('Rate date', [], 'admin'), 'recently_rated DESC'],
            [$translator->trans('Rating score', [], 'admin'), 'score DESC'],
            [$translator->trans('Average rate', [], 'admin'), 'avg_rates DESC'],
            [$translator->trans('Number of rates', [], 'admin'), 'nb_rates DESC'],
            [$translator->trans('Sum of rates', [], 'admin'), 'sum_rates DESC'],
            [$translator->trans('Filename', [], 'admin'), 'file DESC'],
            [$translator->trans('Creation date', [], 'admin'), 'date_creation DESC'],
            [$translator->trans('Post date', [], 'admin'), 'date_available DESC'],
        ];
        $counter = count($available_order_by);

        for ($i = 0; $i < $counter; $i++) {
            $tpl_params['order_by_options'][] = $available_order_by[$i][0];
        }

        $tpl_params['order_by_options_selected'] = [$order_by_index];

        $user_options = [
            'all' => $translator->trans('All', [], 'admin'),
            'user' => $translator->trans('Users', [], 'admin'),
            'guest' => $translator->trans('Guests', [], 'admin'),
        ];

        $tpl_params['user_options'] = $user_options;
        $tpl_params['user_options_selected'] = [$request->query->get('users')];

        $tpl_params['images'] = [];
        foreach ($rateRepository->getRatePerImage($guest_id, $available_order_by[$order_by_index][1], $elements_per_page, $operator_user_filter, $start) as $image) {
            $imageFile = new Image()->setPath((string) $image['path']);
            $thumbnail_src = $this->generateUrl(
                'admin_media',
                ['path' => $imageFile->getPathBasename(), 'derivative' => DerivativeParams::derivativeToUrl(ImageSizeType::THUMB->value), 'image_extension' => $imageFile->getExtension()]
            );
            $image_url = $this->generateUrl('admin_photo', ['image_id' => $image['id']]);

            $rates = $rateRepository->findBy(['image' => $image['id']]);
            $nb_rates = count($rates);

            $tpl_image = [
                'id' => $image['id'],
                'U_THUMB' => $thumbnail_src,
                'U_URL' => $image_url,
                'SCORE_RATE' => $image['score'],
                'AVG_RATE' => round($image['avg_rates'], 2),
                'SUM_RATE' => $image['sum_rates'],
                'NB_RATES' => (int) $image['nb_rates'],
                'NB_RATES_TOTAL' => $nb_rates,
                'FILE' => $image['file'],
                'rates' => [],
            ];

            foreach ($rates as $rate) {
                if (isset($users[$rate->getUser()->getId()])) {
                    $user_rate = $users[$rate->getUser()->getId()];
                } else {
                    $user_rate = '? ' . $rate->getUser()->getId();
                }

                if ($rate->getAnonymousId()) {
                    $user_rate .= '(' . $rate->getAnonymousId() . ')';
                }

                $tpl_image['rates'][] = [
                    'USER' => $user_rate,
                    'user_id' => $rate->getUser()->getId(),
                    'md5sum' => md5($rate->getUser()->getId() . $rate->getImage()->getId() . $rate->getAnonymousId()),
                    'element_id' => $rate->getImage()->getId(),
                    'anonymous_id' => $rate->getAnonymousId(),
                    'rate' => $rate->getRate(),
                    'date' => $rate->getDate(),
                ];
            }

            $tpl_params['images'][] = array_merge($tpl_image, $image);
        }

        $tpl_params['U_PAGE'] = $this->generateUrl('admin_rating');
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_rating');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Rating', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('photos');

        return $this->render('rating_photos.html.twig', $tpl_params);
    }

    #[Route('/admin/rating/users/{start}', name: 'admin_rating_users', defaults: ['start' => 0], requirements: ['start' => '\d+'])]
    public function users(
        Request $request,
        Conf $conf,
        ImageStandardParams $image_std_params,
        TranslatorInterface $translator,
        ImageMapper $imageMapper,
        RateRepository $rateRepository,
        int $start = 0,
    ): Response {
        $tpl_params = [];
        $this->translator = $translator;

        $filter_min_rates = is_numeric($request->query->get('f_min_rates')) ? (int) $request->query->get('f_min_rates') : 2;
        $consensus_top_number = is_numeric($request->query->get('consensus_top_number')) ? (int) $request->query->get('consensus_top_number') : (int) $conf['top_number'];

        // by user aggregation, the latest rates first
        $image_ids = [];
        $by_user_ratings = [];
        foreach ($rateRepository->findBy([], ['date' => 'DESC']) as $rate) {
            $user = $rate->getUser();
            $anonymous_id = $user->getUserInfos()->getStatus() === UserStatusType::GUEST ? $rate->getAnonymousId() : '';
            $user_key = $anonymous_id === '' ? $user->getUsername() : $user->getUsername() . '(' . $anonymous_id . ')';
            $by_user_ratings[$user_key] ??= [
                'uid' => $user->getId(),
                'aid' => $anonymous_id,
                'last_date' => $rate->getDate(),
                'md5sum' => md5($user->getId() . $anonymous_id),
                'rates' => array_fill_keys($conf['rate_items'], []),
            ];
            $by_user_ratings[$user_key]['first_date'] = $rate->getDate();
            $by_user_ratings[$user_key]['rates'][$rate->getRate()][] = [
                'id' => $rate->getImage()->getId(),
                'date' => $rate->getDate(),
            ];
            $image_ids[$rate->getImage()->getId()] = 1;
        }

        // get image tn urls
        $image_urls = [];
        if ($image_ids !== []) {
            $d_params = $image_std_params->getByType(ImageSizeType::SQUARE);
            foreach ($imageMapper->getRepository()->findBy(['id' => array_keys($image_ids)]) as $image) {
                $derivative = new DerivativeImage($image, $d_params);
                $image_urls[$image->getId()] = [
                    'tn' => $this->generateUrl('admin_media', [
                        'path' => $image->getPathBasename(), 'derivative' => $derivative->getUrlType(), 'image_extension' => $image->getExtension(),
                    ]),
                    'page' => $this->generateUrl('picture', ['image_id' => $image->getId(), 'type' => 'file', 'element_id' => $image->getFile()]),
                ];
            }
        }

        $image_averages = [];
        foreach ($rateRepository->calculateAverageByImage() as $average) {
            $image_averages[$average['image']] = $average['avg'];
        }

        $best_rated = [];
        foreach ($imageMapper->getRepository()->findBestRatedImages($consensus_top_number) as $image) {
            $best_rated[$image->getId()] = true;
        }

        // by user stats
        $ratings = [];
        foreach ($by_user_ratings as $user_key => $rating) {
            $c = 0;
            $s = 0;
            $ss = 0;
            $consensus_dev = 0;
            $consensus_dev_top = 0;
            $consensus_dev_top_count = 0;
            foreach ($rating['rates'] as $rate => $rates) {
                $ct = count($rates);
                $c += $ct;
                $s += $ct * $rate;
                $ss += $ct * $rate * $rate;
                foreach ($rates as $id_date) {
                    if (!isset($image_averages[$id_date['id']])) {
                        continue;
                    }

                    $dev = abs($rate - $image_averages[$id_date['id']]);
                    $consensus_dev += $dev;
                    if (isset($best_rated[$id_date['id']])) {
                        $consensus_dev_top += $dev;
                        $consensus_dev_top_count++;
                    }
                }
            }

            if ($c <= $filter_min_rates) {
                continue;
            }

            $consensus_dev /= $c;
            if ($consensus_dev_top_count !== 0) {
                $consensus_dev_top /= $consensus_dev_top_count;
            }

            $var = ($ss - $s * $s / $c) / $c;
            $ratings[$user_key] = $rating + [
                'count' => $c,
                'avg' => $s / $c,
                'cv' => $s == 0 ? -1 : sqrt($var) / ($s / $c), // http://en.wikipedia.org/wiki/Coefficient_of_variation
                'cd' => $consensus_dev,
                'cdtop' => $consensus_dev_top_count !== 0 ? $consensus_dev_top : '',
            ];
        }

        $available_order_by = [
            [$translator->trans('Average rate', [], 'admin'), $this->avg_compare(...)],
            [$translator->trans('Number of rates', [], 'admin'), $this->count_compare(...)],
            [$translator->trans('Variation', [], 'admin'), $this->cv_compare(...)],
            [$translator->trans('Consensus deviation', [], 'admin'), $this->consensus_dev_compare(...)],
            [$translator->trans('Last', [], 'admin'), $this->last_rate_compare(...)],
        ];

        $order_by_index = is_numeric($request->query->get('order_by')) ? (int) $request->query->get('order_by') : 4;
        if (!isset($available_order_by[$order_by_index])) {
            $order_by_index = 4;
        }

        uasort($ratings, $available_order_by[$order_by_index][1]);

        $tpl_params['order_by_options'] = array_column($available_order_by, 0);
        $tpl_params['order_by_options_selected'] = $order_by_index;

        $tpl_params['F_ACTION'] = $this->generateUrl('admin_rating_users', ['start' => $start]);
        $tpl_params['F_MIN_RATES'] = $filter_min_rates;
        $tpl_params['CONSENSUS_TOP_NUMBER'] = $consensus_top_number;
        $tpl_params['available_rates'] = $conf['rate_items'];
        $tpl_params['ratings'] = $ratings;
        $tpl_params['image_urls'] = $image_urls;
        $tpl_params['TN_WIDTH'] = $image_std_params->getByType(ImageSizeType::SQUARE)->getSizing()->getIdealSize()[0];

        $tpl_params['U_PAGE'] = $this->generateUrl('admin_rating');
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_rating');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Rating', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('users');

        return $this->render('rating_users.html.twig', $tpl_params);
    }

    /**
     * @param array{avg: float|int} $a
     * @param array{avg: float|int} $b
     */
    private function avg_compare(array $a, array $b): int
    {
        return $a['avg'] <=> $b['avg'];
    }

    /**
     * @param array{count: int} $a
     * @param array{count: int} $b
     */
    private function count_compare(array $a, array $b): int
    {
        return $a['count'] <=> $b['count'];
    }

    /**
     * @param array{cv: float|int} $a
     * @param array{cv: float|int} $b
     */
    private function cv_compare(array $a, array $b): int
    {
        return $b['cv'] <=> $a['cv'];
    }

    /**
     * @param array{cd: float|int} $a
     * @param array{cd: float|int} $b
     */
    private function consensus_dev_compare(array $a, array $b): int
    {
        return $b['cd'] <=> $a['cd'];
    }

    /**
     * @param array{last_date: ?DateTimeInterface} $a
     * @param array{last_date: ?DateTimeInterface} $b
     */
    private function last_rate_compare(array $a, array $b): int
    {
        return $b['last_date'] <=> $a['last_date'];
    }
}
