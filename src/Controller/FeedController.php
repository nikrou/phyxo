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

use App\Entity\UserFeed;
use App\Notification;
use App\Repository\UserFeedRepository;
use App\Security\AppUserService;
use DateTime;
use FeedItem;
use Phyxo\Conf;
use Psr\Clock\ClockInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Attribute\IsGranted;
use Symfony\Component\Uid\Uuid;
use Symfony\Contracts\Translation\TranslatorInterface;
use UniversalFeedCreator;

class FeedController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'feed-regenerate';

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/notification', name: 'notification')]
    public function notification(TranslatorInterface $translator, UserFeedRepository $userFeedRepository, AppUserService $appUserService, array $publicTemplates): Response
    {
        $tpl_params = [];

        $tpl_params['PAGE_TITLE'] = $translator->trans('Notification');

        $feed = $userFeedRepository->findOneBy(['user' => $appUserService->getUser()]);
        if (is_null($feed)) {
            $feed = new UserFeed();
            $feed->setUser($appUserService->getUser());
            $userFeedRepository->addOrUpdateUserFeed($feed);
        }

        $tpl_params['U_FEED'] = $this->generateUrl('feed', ['feed_id' => $feed->getUuid()]);
        $tpl_params['U_FEED_IMAGE_ONLY'] = $this->generateUrl('feed_image_only', ['feed_id' => $feed->getUuid()]);

        return $this->render(sprintf('%s.html.twig', $publicTemplates['notification']), $tpl_params);
    }

    /**
     * The URL of a feed gives the rights of its owner: a new identifier makes a URL that leaked stop working.
     * The guest feed is shared by all the visitors: it is not changed.
     */
    #[Route('/notification/regenerate', name: 'notification_regenerate', methods: ['POST'])]
    #[IsGranted('ROLE_NORMAL')]
    public function regenerate(Request $request, TranslatorInterface $translator, UserFeedRepository $userFeedRepository, AppUserService $appUserService): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again'));

            return $this->redirectToRoute('notification');
        }

        $feed = $userFeedRepository->findOneBy(['user' => $appUserService->getUser()]);
        if (!is_null($feed)) {
            $feed->setUuid(Uuid::v4()->toRfc4122());
            $userFeedRepository->addOrUpdateUserFeed($feed);
            $this->addFlash('success', $translator->trans('The URL of your feeds has been changed: the previous URL no longer works.'));
        }

        return $this->redirectToRoute('notification');
    }

    #[Route('/feed/{feed_id}', name: 'feed', defaults: ['image_only' => false])]
    #[Route('/feed/{feed_id}/image-only', name: 'feed_image_only', defaults: ['image_only' => true])]
    public function feed(
        string $feed_id,
        Conf $conf,
        UserFeedRepository $userFeedRepository,
        Notification $notification,
        TranslatorInterface $translator,
        ClockInterface $clock,
        bool $image_only = false,
    ): Response {
        $feed = $userFeedRepository->findOneBy(['uuid' => $feed_id]);
        if (is_null($feed)) {
            throw $this->createNotFoundException($translator->trans('Unknown feed identifier'));
        }

        // the identifier of the feed gives the rights of its owner: a feed reader has no session
        $owner = $feed->getUser();

        // mutable: UserFeed::$last_check is mapped as a mutable date
        $now = DateTime::createFromInterface($clock->now());

        $rss = new UniversalFeedCreator();
        $rss->title = $conf['gallery_title'];
        $rss->title .= ' (as ' . $owner->getUserIdentifier() . ')';

        $rss->link = $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

        $news = [];
        if (!$image_only) {
            $news = $notification->news($owner, $feed->getLastCheck(), $now, true, true);
            if ($news !== []) {
                $item = new FeedItem();
                $item->title = $translator->trans('New on {date}', ['date' => $now->format('Y-m-d H:i:s')]);
                $item->link = $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL);

                // content creation
                $item->description = '<ul>';
                foreach ($news as $line) {
                    $item->description .= '<li>' . $line . '</li>';
                }

                $item->description .= '</ul>';
                $item->descriptionHtmlSyndicated = true;

                $item->date = $now->format('c');
                $item->author = $conf['rss_feed_author'];
                $item->guid = sprintf('%s', $now->getTimestamp());

                $rss->addItem($item);

                $feed->setLastCheck($now);
                $userFeedRepository->addOrUpdateUserFeed($feed);
            }
        }

        // update the last check from time to time to avoid deletion by maintenance tasks: not in the future, which would
        // hide the news until then
        if ($news === [] && (is_null($feed->getLastCheck()) || $feed->getLastCheck() < $clock->now()->modify('-30 days'))) {
            $feed->setLastCheck($now);
            $userFeedRepository->addOrUpdateUserFeed($feed);
        }

        $dates = $notification->get_recent_post_dates_array($owner, $conf['recent_post_dates']['RSS']);

        foreach ($dates as $date_detail) { // for each recent post date we create a feed item
            $item = new FeedItem();
            $date = $date_detail['date_available'];
            $item->title = $notification->get_title_recent_post_date($date_detail);
            $item->link = $this->generateUrl(
                'calendar_by_day',
                [
                    'date_type' => 'posted',
                    'view_type' => 'calendar',
                    'year' => $date->format('Y'),
                    'month' => $date->format('m'),
                    'day' => $date->format('d'),
                ],
                UrlGeneratorInterface::ABSOLUTE_URL
            );

            $item->description .= '<a href="' . $this->generateUrl('homepage', [], UrlGeneratorInterface::ABSOLUTE_URL) . '">' . $conf['gallery_title'] . '</a><br> ';
            $item->description .= $notification->get_html_description_recent_post_date($date_detail);

            $item->descriptionHtmlSyndicated = true;

            $item->date = $date->format('c');
            $item->author = $conf['rss_feed_author'];
            $item->guid = 'pics-' . $date->format('c');

            $rss->addItem($item);
        }

        return new Response($rss->createFeed('RSS2.0'), Response::HTTP_OK, ['Content-Type' => 'application/rss+xml; charset=UTF-8']);
    }
}
