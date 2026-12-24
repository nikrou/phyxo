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

use App\Notification;
use App\Repository\UserMailNotificationRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * The pages opened from the links of the notification mails. The recipient may not be connected: the key of the link
 * identifies the subscription. It cannot be guessed, so another site cannot forge the form.
 */
class NotificationSubscriptionController extends AbstractController
{
    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/notification/subscribe/{check_key}', name: 'notification_subscribe', defaults: ['subscribe' => true], methods: ['GET', 'POST'])]
    #[Route('/notification/unsubscribe/{check_key}', name: 'notification_unsubscribe', defaults: ['subscribe' => false], methods: ['GET', 'POST'])]
    public function change(
        Request $request,
        string $check_key,
        bool $subscribe,
        UserMailNotificationRepository $userMailNotificationRepository,
        Notification $notification,
        array $publicTemplates,
    ): Response {
        $subscription = $userMailNotificationRepository->findOneBy(['check_key' => $check_key]);
        if (is_null($subscription)) {
            throw $this->createNotFoundException('Unknown subscription');
        }

        // a GET changes nothing: mail scanners open the links of the mails
        if ($request->isMethod('POST')) {
            if ($subscribe) {
                $notification->subscribe_notification_by_mail(false, [$check_key]);
            } else {
                $notification->unsubscribe_notification_by_mail(false, [$check_key]);
            }

            foreach ($notification->getErrors() as $error) {
                $this->addFlash('error', $error);
            }

            return $this->redirectToRoute($subscribe ? 'notification_subscribe' : 'notification_unsubscribe', ['check_key' => $check_key]);
        }

        return $this->render(sprintf('%s.html.twig', $publicTemplates['notification_subscription']), [
            'subscribe' => $subscribe,
            'done' => $subscription->getEnabled() === $subscribe,
        ]);
    }
}
