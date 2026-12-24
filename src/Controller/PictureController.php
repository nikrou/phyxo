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

use App\DataMapper\AlbumMapper;
use App\DataMapper\CommentMapper;
use App\DataMapper\ImageMapper;
use App\DataMapper\RateMapper;
use App\DataMapper\TagMapper;
use App\DataMapper\TagProposalMapper;
use App\DataMapper\UserMapper;
use App\Entity\Image;
use App\Entity\Tag;
use App\Entity\TagProposal;
use App\Entity\User;
use App\Enum\ImageSizeType;
use App\Enum\PictureSectionType;
use App\Enum\TagPermissionEnum;
use App\Enum\TagProposalAction;
use App\Events\HistoryEvent;
use App\Exception\CommentRejectedException;
use App\Form\DeleteCommentType;
use App\Form\EditCommentType;
use App\Form\ImageCommentType;
use App\Form\ValidateCommentType;
use App\Metadata;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Repository\FavoriteRepository;
use App\Repository\ImageAlbumRepository;
use App\Repository\RateRepository;
use App\Security\AppUserService;
use App\Security\TagVoter;
use DateTime;
use DateTimeInterface;
use IntlDateFormatter;
use LogicException;
use Phyxo\Conf;
use Phyxo\Functions\Utils;
use Phyxo\Image\ImageStandardParams;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Path;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\Cookie;
use Symfony\Component\HttpFoundation\File\Exception\AccessDeniedException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Requirement\EnumRequirement;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class PictureController extends AbstractController
{
    public const string RATE_CSRF_TOKEN_ID = 'rate-picture';

    private UserMapper $userMapper;
    private TranslatorInterface $translator;

    /**
     * @param array{current_day?: DateTimeInterface, date_type?: string, year?: int, month?: int, day?: int} $extra
     * @param array<string, string>                                                                          $publicTemplates
     */
    #[Route(
        '/picture/{image_id}/{section}/{element_id}',
        name: 'picture',
        requirements: ['section' => new EnumRequirement(PictureSectionType::class), 'element_id' => '.+']
    )]
    public function picture(
        Request $request,
        int $image_id,
        string $element_id,
        Conf $conf,
        AlbumMapper $albumMapper,
        ImageStandardParams $image_std_params,
        TagMapper $tagMapper,
        TagProposalMapper $tagProposalMapper,
        UserMapper $userMapper,
        CommentMapper $commentMapper,
        ImageMapper $imageMapper,
        Metadata $metadata,
        TranslatorInterface $translator,
        RateRepository $rateRepository,
        FavoriteRepository $favoriteRepository,
        ImageAlbumRepository $imageAlbumRepository,
        EventDispatcherInterface $eventDispatcher,
        AppUserService $appUserService,
        array $publicTemplates,
        string $rootProjectDir,
        PictureSectionType $section = PictureSectionType::ALBUM,
        array $extra = [],
    ): Response {
        $this->translator = $translator;
        $tpl_params = [];
        $this->userMapper = $userMapper;

        // whatever the section and element in the URL, the image itself must be visible to the user
        if (!$imageMapper->getRepository()->isAuthorizedToUser($image_id, VisibleImageCriteria::forUser($appUserService->getUser()))) {
            throw new AccessDeniedHttpException('Access denied to that image');
        }

        $album = null;
        $order_by = $conf['order_by'];
        $items = [];
        $calendar_route_params = [];
        if ($section === PictureSectionType::LIST) {
            $tpl_params['TITLE'] = $translator->trans('Random photos');
            foreach ($imageMapper->getRepository()->searchDistinctId(VisibleImageCriteria::forUser($appUserService->getUser()), $order_by) as $image) {
                $items[] = $image->getId();
            }
        } elseif ($section === PictureSectionType::FROM_CALENDAR) {
            if (!isset($extra['current_day'], $extra['date_type'], $extra['year'], $extra['month'], $extra['day'])) {
                throw new LogicException('Missing calendar parameters to display picture from calendar.');
            }

            $calendar_route_params = [
                'date_type' => $extra['date_type'],
                'year' => $extra['year'], 'month' => sprintf('%02d', $extra['month']), 'day' => sprintf('%02d', $extra['day']),
            ];

            foreach ($imageMapper->getRepository()->findImagesPerDate($extra['current_day'], $extra['date_type'], VisibleImageCriteria::forUser($appUserService->getUser())) as $image) {
                $items[] = $image->getId();
            }
        } else {
            $album = $albumMapper->getRepository()->find((int) $element_id);
            if (!is_null($album) && in_array($album->getId(), $appUserService->getUser()->getUserInfos()->getForbiddenAlbums())) {
                throw new AccessDeniedHttpException('Access denied to that album');
            }

            $order_by = array_merge($album?->getImageOrders() ?? [], $order_by);
            foreach ($imageMapper->getRepository()->searchDistinctIdInAlbum((int) $element_id, VisibleImageCriteria::forUser($appUserService->getUser()), $order_by) as $image) {
                $items[] = $image->getId();
            }
        }

        $tpl_params['items'] = $items;

        if ($items !== []) {
            $tpl_params = array_merge(
                $tpl_params,
                $imageMapper->getPicturesFromSelection($element_id, $section, $items, 0, $extra)
            );

            $tpl_params['derivative_params_square'] = $image_std_params->getByType(ImageSizeType::SQUARE);
            $tpl_params['derivative_params_medium'] = $image_std_params->getByType(ImageSizeType::MEDIUM);
            $tpl_params['derivative_params_large'] = $image_std_params->getByType(ImageSizeType::LARGE);
            $tpl_params['derivative_params_xxlarge'] = $image_std_params->getByType(ImageSizeType::XXLARGE);
        }

        $image = $imageMapper->getRepository()->find($image_id);
        $picture = $image->toArray();
        $picture['image'] = $image;

        if ($conf['picture_download_icon']) {
            $picture['U_DOWNLOAD'] = $this->generateUrl('download_picture', ['image_id' => $image_id]);
        }

        $tpl_params['album'] = $album;
        $tpl_params['current'] = $picture;
        $tpl_params['current']['derivatives'] = $image_std_params->getAll($image);
        $tpl_params['section'] = $section->value;
        $tpl_params['element_id'] = $element_id;

        if ($items !== []) {
            $current_index = array_search($image_id, $items, true);
            if ($current_index > 0) {
                if ($section === PictureSectionType::FROM_CALENDAR) {
                    $tpl_params['first'] = [
                        'U_IMG' => $this->generateUrl(
                            'picture_from_calendar',
                            ['image_id' => $items[0], ...$calendar_route_params]
                        ),
                    ];

                    $tpl_params['previous'] = [
                        'U_IMG' => $this->generateUrl(
                            'picture_from_calendar',
                            ['image_id' => $items[$current_index - 1], ...$calendar_route_params]
                        ),
                    ];
                } else {
                    $tpl_params['first'] = [
                        'U_IMG' => $this->generateUrl('picture', ['image_id' => $items[0], 'section' => $section->value, 'element_id' => $element_id]),
                    ];
                    $tpl_params['previous'] = [
                        'U_IMG' => $this->generateUrl('picture', ['image_id' => $items[$current_index - 1], 'section' => $section->value, 'element_id' => $element_id]),
                    ];
                }
            }

            if ($current_index < (count($items) - 1)) {
                if ($section === PictureSectionType::FROM_CALENDAR) {
                    $tpl_params['last'] = [
                        'U_IMG' => $this->generateUrl(
                            'picture_from_calendar',
                            ['image_id' => $items[count($items) - 1], ...$calendar_route_params]
                        ),
                    ];
                    $tpl_params['next'] = [
                        'U_IMG' => $this->generateUrl(
                            'picture_from_calendar',
                            ['image_id' => $items[$current_index + 1], ...$calendar_route_params]
                        ),
                    ];
                } else {
                    $tpl_params['last'] = [
                        'U_IMG' => $this->generateUrl(
                            'picture',
                            [
                                'image_id' => $items[count($items) - 1],
                                'section' => $section->value,
                                'element_id' => $element_id,
                            ]
                        ),
                    ];
                    $tpl_params['next'] = [
                        'U_IMG' => $this->generateUrl('picture', ['image_id' => $items[$current_index + 1], 'section' => $section->value, 'element_id' => $element_id]),
                    ];
                }
            }

            $tpl_params['DISPLAY_NAV_BUTTONS'] = $conf['picture_navigation_icons'];
            $tpl_params['DISPLAY_NAV_THUMB'] = $conf['picture_navigation_thumb'];
        }

        if ($section === PictureSectionType::LIST) {
            $tpl_params['U_UP'] = $this->generateUrl('random_list', ['list' => $element_id]);
        } else {
            $tpl_params['U_UP'] = $this->generateUrl('album', ['album_id' => (int) $element_id]);
        }

        $deriv_type = $request->cookies->has('picture_deriv') ? $request->cookies->get('picture_deriv') : $conf['derivative_default_size'];
        $tpl_params['current']['selected_derivative'] = $tpl_params['current']['derivatives'][$deriv_type];

        $unique_derivatives = [];
        foreach ($tpl_params['current']['derivatives'] as $_type => $derivative) {
            if ($_type === ImageSizeType::SQUARE->value || $_type === ImageSizeType::THUMB->value) {
                continue;
            }

            if (!array_key_exists($_type, $image_std_params->getDefinedTypeMap())) {
                continue;
            }

            $unique_derivatives[$_type] = $derivative;
        }

        $tpl_params['U_METADATA'] = $this->generateUrl('picture', ['image_id' => $image_id, 'section' => $section->value, 'element_id' => $element_id, 'metadata' => '']);
        $tpl_params['current']['unique_derivatives'] = $unique_derivatives;

        $fmt = new IntlDateFormatter($request->attributes->get('_locale'), IntlDateFormatter::FULL, IntlDateFormatter::NONE);
        $tpl_params['INFO_POSTED_DATE'] = [
            'label' => $fmt->format($picture['date_available']),
            'url' => $this->generateUrl(
                'calendar_by_day',
                [
                    'date_type' => 'posted', 'year' => $picture['date_available']->format('Y'),
                    'month' => $picture['date_available']->format('m'), 'day' => $picture['date_available']->format('d'),
                ]
            ),
        ];

        if ($picture['date_creation']) {
            $tpl_params['INFO_CREATION_DATE'] = [
                'label' => $fmt->format($picture['date_creation']),
                'url' => $this->generateUrl(
                    'calendar_by_day',
                    [
                        'date_type' => 'created', 'year' => $picture['date_creation']->format('Y'),
                        'month' => $picture['date_creation']->format('m'), 'day' => $picture['date_creation']->format('d'),
                    ]
                ),
            ];
        } else {
            $tpl_params['INFO_CREATION_DATE'] = [
                'label' => 'N/A',
                'url' => $this->generateUrl('calendar', ['date_type' => 'created']),
            ];
        }

        if (!empty($picture['author'])) {
            $tpl_params['INFO_AUTHOR'] = $picture['author'];
        }

        if (!empty($picture['comment'])) {
            $tpl_params['COMMENT_IMG'] = $picture['comment'];
        }

        $tpl_params['INFO_VISITS'] = $picture['hit'];
        $tpl_params['INFO_FILE'] = $picture['file'];

        if (!empty($picture['filesize'])) {
            $tpl_params['INFO_FILESIZE'] = $translator->trans('{size} Kb', ['size' => $picture['filesize']]);
        }

        if (isset($picture['width'], $picture['height'])) {
            $tpl_params['INFO_DIMENSIONS'] = $picture['width'] . '*' . $picture['height'];
        }

        $tpl_params['display_info'] = $conf['picture_informations'];

        // admin links
        if ($userMapper->isAdmin()) {
            if (!is_null($album)) {
                $tpl_params['U_SET_AS_REPRESENTATIVE'] = $this->generateUrl(
                    'picture',
                    [
                        'image_id' => $image_id,
                        'section' => $section->value,
                        'element_id' => $element_id,
                        'action' => 'set_as_representative',
                    ]
                );
            }

            $tpl_params['U_CADDIE'] = $this->generateUrl(
                'picture',
                [
                    'image_id' => $image_id,
                    'section' => $section->value,
                    'element_id' => $element_id,
                    'action' => 'add_to_caddie',
                ]
            );
            $tpl_params['U_PHOTO_ADMIN'] = $this->generateUrl('admin_photo', ['image_id' => $image_id, 'album_id' => (int) $element_id]);

            $tpl_params['available_permission_levels'] = Utils::getPrivacyLevelOptions($translator, $conf['available_permission_levels']);
        }

        if (!$appUserService->isGuest() && $conf['picture_favorite_icon']) {
            // verify if the picture is already in the favorite of the user
            $is_favorite = $favoriteRepository->isFavorite($appUserService->getUser()->getId(), $image_id);
            $tpl_params['favorite'] = [
                'IS_FAVORITE' => $is_favorite,
                'U_FAVORITE' => $this->generateUrl($is_favorite ? 'remove_from_favorites' : 'add_to_favorites', ['image_id' => $image_id]),
            ];
        }

        $image = $imageMapper->getRepository()->find($image_id);
        $image->setHit($image->getHit() + 1);
        $imageMapper->getRepository()->addOrUpdateImage($image);

        $tags = $tagMapper->getRelatedTags($image_id);
        $tpl_params['related_tags'] = $this->getRelatedTags($tags, $tagProposalMapper->findVisible($image, $appUserService->getUser()));

        $tpl_params['TAGS_PERMISSION_ADD'] = (int) $this->isGranted(TagVoter::ADD, $image);
        $tpl_params['TAGS_PERMISSION_DELETE'] = (int) $this->isGranted(TagVoter::DELETE, $image);
        if (isset($conf[TagPermissionEnum::ADD_EXISTING_ONLY->value])) {
            $tpl_params['TAGS_PERMISSION_ALLOW_CREATION'] = $conf[TagPermissionEnum::ADD_EXISTING_ONLY->value] == 1 ? 0 : 1;
        } else {
            $tpl_params['TAGS_PERMISSION_ALLOW_CREATION'] = 1;
        }

        $tpl_params['related_categories'] = [];
        foreach ($imageAlbumRepository->getRelatedAlbum($image_id, $appUserService->getUser()->getUserInfos()->getForbiddenAlbums()) as $image_album) {
            $tpl_params['related_categories'][] = $albumMapper->getBreadcrumb($image_album->getAlbum())[0];
        }

        if ($conf['rate']) {
            $tpl_params = array_merge($tpl_params, $this->addRateInfos($rateRepository, $conf, $image, $request, $appUserService->getUser()));
        }

        if ($conf['show_exif'] || $conf['show_iptc']) {
            $tpl_params = array_merge($tpl_params, $this->addMetadataInfos($metadata, $conf, Path::makeAbsolute($picture['path'], $rootProjectDir)));
        }

        if ($conf['activate_comments']) {
            $tpl_params['COMMENT_COUNT'] = $commentMapper->getRepository()->countForImage($image_id, $userMapper->isAdmin());

            if ($tpl_params['COMMENT_COUNT'] > 0) {
                $redirectRoute = $this->generateUrl('picture', ['image_id' => $image_id, 'section' => $section->value, 'element_id' => $element_id]);

                // the page has no pagination: it shows the latest comments, whatever their order
                $comments = $commentMapper->getRepository()->getCommentsOnImage($image_id, 'DESC', $conf['nb_comment_page'], 0, $userMapper->isAdmin());
                if ($conf['comments_order'] === 'ASC') {
                    $comments = array_reverse($comments);
                }

                foreach ($comments as $comment) {
                    $comment_image_album = $comment->getImage()->getImageAlbums()->first();
                    if ($comment_image_album === false) {
                        throw new LogicException(sprintf('Image %d does not belong to any album.', $comment->getImage()->getId()));
                    }

                    $tpl_comment = [
                        'comment' => $comment,
                        'image_url' => $this->generateUrl(
                            'picture',
                            [
                                'image_id' => $comment->getImage()->getId(),
                                'element_id' => $comment_image_album->getAlbum()->getId(),
                                'section' => PictureSectionType::ALBUM->value,
                            ]
                        ),
                    ];

                    $tpl_comment['IN_EDIT'] = false;

                    if ($appUserService->canManageComment('edit', $comment->getUser()->getId())) {
                        if ($request->query->get('comment_id') && $request->query->get('comment_id') == $comment->getId()) {
                            $tpl_comment['IN_EDIT'] = true;
                            $editForm = $this->createForm(
                                EditCommentType::class,
                                $comment,
                                [
                                    'redirect' => $redirectRoute,
                                    'action' => $this->generateUrl('comment_update', ['comment_id' => $comment->getId()]),
                                ]
                            );
                            $tpl_comment['FORM'] = $editForm->createView();
                            $tpl_comment['U_CANCEL'] = $redirectRoute;
                        }

                        $tpl_comment['U_EDIT'] = $this->generateUrl(
                            'picture',
                            [
                                '_fragment' => 'comment-' . $comment->getId(),
                                'comment_id' => $comment->getId(),
                                'image_id' => $image_id,
                                'section' => $section->value,
                                'element_id' => $element_id,
                            ]
                        );
                    }

                    if ($appUserService->canManageComment('validate', $comment->getUser()->getId()) && !$comment->isValidated()) {
                        $validateForm = $this->createForm(
                            ValidateCommentType::class,
                            $comment,
                            [
                                'id' => $comment->getId(),
                                'redirect' => $redirectRoute,
                                'action' => $this->generateUrl('comment_validate', ['comment_id' => $comment->getId()]),
                            ]
                        );
                        $tpl_comment['VALIDATE_FORM'] = $validateForm->createView();
                    }

                    if ($appUserService->canManageComment('delete', $comment->getUser()->getId())) {
                        $deleteForm = $this->createForm(
                            DeleteCommentType::class,
                            $comment,
                            [
                                'id' => $comment->getId(),
                                'redirect' => $redirectRoute,
                                'action' => $this->generateUrl('comment_delete', ['comment_id' => $comment->getId()]),
                            ]
                        );

                        $tpl_comment['DELETE_FORM'] = $deleteForm->createView();
                    }

                    $tpl_params['comments'][] = $tpl_comment;
                }

                if ($tpl_params['COMMENT_COUNT'] > $conf['comments_page_nb_comments']) {
                    $tpl_params['MORE_COMMENTS'] = $this->generateUrl('comments', ['album' => $element_id]);
                }
            }

            $tpl_params['show_add_comment_form'] = true;
            if ($appUserService->isGuest() && !$conf['comments_forall']) {
                $tpl_params['show_add_comment_form'] = false;
            }

            if ($tpl_params['show_add_comment_form']) {
                $comment_form = $this->createForm(ImageCommentType::class);
                $comment_form->handleRequest($request);

                if ($comment_form->isSubmitted() && $comment_form->isValid()) {
                    $imageCommentModel = $comment_form->getData();

                    try {
                        $comment = $commentMapper->submitComment(
                            $image,
                            (string) $imageCommentModel->getContent(),
                            $imageCommentModel->getAuthor(),
                            $imageCommentModel->getMailAddress(),
                            $imageCommentModel->getWebsiteUrl(),
                            $request->getClientIp()
                        );

                        if ($comment->isValidated()) {
                            $this->addFlash('success', $translator->trans('Your comment has been registered'));
                        } else {
                            $this->addFlash('success', $translator->trans('An administrator must authorize your comment before it is visible.'));
                        }

                        return $this->redirectToRoute('picture', ['image_id' => $image_id, 'section' => $section->value, 'element_id' => $element_id]);
                    } catch (CommentRejectedException $commentRejectedException) {
                        foreach ($commentRejectedException->getReasons() as $reason) {
                            $comment_form->addError(new FormError($reason));
                        }
                    }
                }

                $tpl_params['comment_form'] = $comment_form->createView();
            }
        }

        if ($section === PictureSectionType::LIST) {
            $tpl_params['TITLE'] = [[
                'url' => $this->generateUrl('random_list', ['list' => $element_id]),
                'label' => $translator->trans('Random photos'),
            ]];
        } elseif ((is_countable($tpl_params['related_categories']) ? count($tpl_params['related_categories']) : 0) > 1) {
            // @TODO: assign TITLE another way
            $tpl_params['TITLE'] = [$tpl_params['related_categories'][0]];
        } else {
            $tpl_params['TITLE'] = $tpl_params['related_categories'];
        }

        $historyEvent = new HistoryEvent($section);
        $historyEvent->setImage($image);
        if (!is_null($album)) {
            $historyEvent->setAlbum($album);
        }

        if ($tags !== []) {
            $historyEvent->setTagIds(
                implode(
                    ',',
                    array_map(
                        fn ($tag): int => $tag->getId(),
                        $tags
                    )
                )
            );
        }

        $historyEvent->setIp($request->getClientIp());
        $eventDispatcher->dispatch($historyEvent);

        $tpl_params['TITLE'][] = ['label' => $picture['name']];
        $tpl_params['SECTION_TITLE'] = '<a href="' . $this->generateUrl('homepage') . '">' . $translator->trans('Home') . '</a>';

        return $this->render(sprintf('%s.html.twig', $publicTemplates['picture']), $tpl_params);
    }

    #[Route(
        '/picture/{image_id}/{section}/{start}',
        name: 'picture_by_type',
        defaults: ['start' => 0],
        requirements: [
            'section' => new EnumRequirement(
                [PictureSectionType::FAVORITES, PictureSectionType::MOST_VISITED, PictureSectionType::RECENT_PICS, PictureSectionType::BEST_RATED],
            ),
            'start' => '\d+',
        ],
    )]
    public function picturesByTypes(int $image_id, PictureSectionType $section = PictureSectionType::ALBUM): Response
    {
        return $this->forward(
            PictureController::class . '::picture',
            [
                'image_id' => $image_id,
                'section' => $section->value,
                'element_id' => 'n/a',
            ]
        );
    }

    #[Route('/picture/{image_id}/search/{search_id}', name: 'picture_by_search')]
    public function pictureBySearch(int $image_id, int $search_id): Response
    {
        return $this->forward(
            PictureController::class . '::picture',
            [
                'image_id' => $image_id,
                'section' => PictureSectionType::SEARCH->value,
                'element_id' => $search_id,
            ]
        );
    }

    #[Route(
        '/picture/{image_id}/calendar/{date_type}/{year}/{month}/{day}',
        name: 'picture_from_calendar',
        requirements: ['image_id' => '\d+', 'date_type' => 'created|posted', 'year' => '\d{4}', 'month' => '\d{2}', 'day' => '\d{2}']
    )]
    public function pictureFromCalendar(int $image_id, int $year, int $month, int $day, string $date_type): Response
    {
        $current_day = new DateTime(sprintf('%d-%02d-%02d', $year, $month, $day));

        return $this->forward(
            PictureController::class . '::picture',
            [
                'image_id' => $image_id,
                'section' => PictureSectionType::FROM_CALENDAR->value,
                'element_id' => 'extra',
                'extra' => ['year' => $year, 'month' => $month, 'day' => $day, 'current_day' => $current_day, 'date_type' => $date_type],
            ]
        );
    }

    /**
     * @return array<string, mixed>
     */
    protected function addRateInfos(RateRepository $rateRepository, Conf $conf, Image $image, Request $request, ?User $user): array
    {
        $tpl_params = [];

        $rate_summary = ['count' => 0, 'score' => $image->getRatingScore(), 'average' => null];
        if (!is_null($rate_summary['score'])) {
            $calculated_rate = $rateRepository->calculateRateSummary($image->getId());
            $rate_summary['count'] = $calculated_rate['count'];
            $rate_summary['average'] = round($calculated_rate['average'], 2);
        }

        $tpl_params['rate_summary'] = $rate_summary;

        $user_rate = null;
        $anonymous_id = null;
        if ($conf['rate_anonymous'] || $this->userMapper->isClassicUser()) {
            if ($rate_summary['count'] > 0) {
                if (!$this->userMapper->isClassicUser()) {
                    $anonymous_id = $request->getClientIp();
                }

                $rate = $rateRepository->findOneBy([
                    'user' => $user->getId(),
                    'image' => $image->getId(),
                    'anonymous_id' => $anonymous_id,
                ]);
                if (!is_null($rate)) {
                    $user_rate = $rate->getRate();
                }
            }

            $tpl_params['rating'] = [
                'F_ACTION' => $this->generateUrl('picture_rate'),
                'image_id' => $image->getId(),
                'USER_RATE' => $user_rate,
                'marks' => $conf['rate_items'],
            ];
        }

        return $tpl_params;
    }

    #[Route('/rate', name: 'picture_rate', methods: ['POST'])]
    public function rate(Request $request, ImageMapper $imageMapper, Conf $conf, RateMapper $rateMapper, AppUserService $appUserService, TranslatorInterface $translator): Response
    {
        $result = [];
        $result['score'] = null;

        if ($request->isMethod('POST')) {
            if (!$imageMapper->getRepository()->isAuthorizedToUser($request->request->getInt('image_id'), VisibleImageCriteria::forUser($appUserService->getUser()))) {
                throw new AccessDeniedException('Cannot rate that image');
            }

            if (!$this->isCsrfTokenValid(self::RATE_CSRF_TOKEN_ID, $request->request->getString('_token'))) {
                $this->addFlash('error', $translator->trans('Invalid security token, please try again'));

                return $this->redirectToRoute('picture', ['image_id' => $request->request->get('image_id'), 'section' => $request->request->get('section'), 'element_id' => $request->request->get('element_id')]);
            }

            if (!$appUserService->isGuest() || $conf['rate_anonymous']) {
                $result = $rateMapper->ratePicture(
                    $request->request->getInt('image_id'),
                    $request->request->getInt('rating'),
                    $request->getClientIp(),
                    $request->cookies->has('anonymous_rater') ? $request->cookies->get('anonymous_rater') : $request->getClientIp()
                );
            }

            if (is_null($result['score'])) {
                throw new AccessDeniedException('Forbidden or rate not in ' . implode(',', $conf['rate_items']));
            }
        }

        $response = new RedirectResponse(
            $this->generateUrl(
                'picture',
                ['image_id' => $request->request->get('image_id'), 'section' => $request->request->get('section'), 'element_id' => $request->request->get('element_id')]
            )
        );
        if (!is_null($result['score']) && $appUserService->isGuest()) {
            $cookie = Cookie::create('anonymous_rater', $request->getClientIp(), strtotime('+1year'));
            $response->headers->setCookie($cookie);
        }

        return $response;
    }

    /**
     * @return array<string, mixed>
     */
    protected function addMetadataInfos(Metadata $metadata, Conf $conf, string $path): array
    {
        $tpl_params = [];

        if ($conf['show_exif'] && function_exists('exif_read_data')) {
            $exif_mapping = [];
            foreach ($conf['show_exif_fields'] as $field) {
                $exif_mapping[$field] = $field;
            }

            $exif = $metadata->getExifData($path, $exif_mapping);

            if ($exif !== []) {
                $tpl_meta = [
                    'TITLE' => $this->translator->trans('EXIF Metadata'),
                    'lines' => [],
                ];

                foreach ($conf['show_exif_fields'] as $field) {
                    if (!str_contains((string) $field, ';')) {
                        if (isset($exif[$field])) {
                            $key = $this->translator->trans('exif_field_' . $field);

                            $tpl_meta['lines'][$key] = $exif[$field];
                        }
                    } else {
                        $tokens = explode(';', (string) $field);
                        if (isset($exif[$field])) {
                            $key = $tokens[1];
                            $key = $this->translator->trans('exif_field_' . $key);

                            $tpl_meta['lines'][$key] = $exif[$field];
                        }
                    }
                }

                $tpl_params['metadata'][] = $tpl_meta;
            }
        }

        if ($conf['show_iptc']) {
            $iptc = $metadata->getIptcData($path, $conf['show_iptc_mapping'], ', ');

            if ($iptc !== []) {
                $tpl_meta = [
                    'TITLE' => $this->translator->trans('IPTC Metadata'),
                    'lines' => [],
                ];

                foreach ($iptc as $field => $value) {
                    $key = $this->translator->trans($field);

                    $tpl_meta['lines'][$key] = $value;
                }

                $tpl_params['metadata'][] = $tpl_meta;
            }
        }

        return $tpl_params;
    }

    /**
     * @param Tag[]             $tags
     * @param list<TagProposal> $proposals
     *
     * @return list<array<string, mixed>>
     */
    private function getRelatedTags(array $tags, array $proposals): array
    {
        $pendingDeletions = [];
        $pendingAdditions = [];
        foreach ($proposals as $proposal) {
            if ($proposal->getAction() === TagProposalAction::DELETE) {
                $pendingDeletions[] = $proposal->getTag()?->getId();
            } else {
                $pendingAdditions[] = ['id' => $proposal->getTag()?->getId(), 'name' => $proposal->getTagName(), 'URL' => null, 'U_TAG_IMAGE' => null, 'pending' => 'add'];
            }
        }

        $relatedTags = [];
        foreach ($tags as $tag) {
            $url = $this->generateUrl('images_by_tags', ['tag_ids' => $tag->toUrl()]);
            $relatedTags[] = [
                ...$tag->toArray(),
                'URL' => $url,
                'U_TAG_IMAGE' => $url,
                'pending' => in_array($tag->getId(), $pendingDeletions, true) ? 'delete' : null,
            ];
        }

        return [...$relatedTags, ...$pendingAdditions];
    }
}
