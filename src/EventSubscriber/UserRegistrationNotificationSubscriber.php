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

namespace App\EventSubscriber;

use App\DataMapper\UserMapper;
use App\Entity\User;
use App\Events\UserRegisteredEvent;
use App\Repository\UserRepository;
use App\Services\GalleryUrlGenerator;
use Override;
use Phyxo\Conf;
use Psr\Log\LoggerInterface;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Contracts\Translation\TranslatorInterface;

class UserRegistrationNotificationSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly MailerInterface $mailer,
        private Conf $conf,
        private readonly GalleryUrlGenerator $galleryUrlGenerator,
        private readonly UserMapper $userMapper,
        private readonly UserRepository $userRepository,
        private readonly TranslatorInterface $translator,
        private readonly LoggerInterface $logger,
    ) {
    }

    #[Override]
    public static function getSubscribedEvents(): array
    {
        return [
            UserRegisteredEvent::class => 'onUserRegistered',
        ];
    }

    public function onUserRegistered(UserRegisteredEvent $event): void
    {
        if (!$this->conf['email_admin_on_new_user']) {
            return;
        }

        $recipients = array_map(
            static fn (User $user): Address => new Address((string) $user->getMailAddress(), $user->getUserIdentifier()),
            $this->userRepository->findAdministratorsWithMailAddress()
        );
        if ($recipients === []) {
            return;
        }

        $webmaster = $this->userMapper->getWebmaster();
        $from = empty($this->conf['mail_sender_email'])
            ? new Address($webmaster->getMailAddress() ?: $recipients[0]->getAddress(), $webmaster->getUserIdentifier())
            : new Address($this->conf['mail_sender_email'], $this->conf['mail_sender_name'] ?? '');

        $user = $event->getUser();
        $subject = $this->translator->trans('New user: {username}', ['username' => $user->getUserIdentifier()], 'admin');

        $message = new TemplatedEmail()
            ->subject($subject)
            ->from($from)
            ->replyTo($from)
            ->to(...$recipients)
            ->textTemplate('mail/text/new_user.text.twig')
            ->htmlTemplate('mail/html/new_user.html.twig')
            ->context([
                'GALLERY_TITLE' => $this->conf['gallery_title'],
                'GALLERY_URL' => $this->galleryUrlGenerator->generate('homepage'),
                'CONTACT_MAIL' => $webmaster->getMailAddress(),
                'MAIL_TITLE' => $subject,
                'MAIL_THEME' => $this->conf['mail_theme'],
                'user' => $user,
                'user_url' => $this->galleryUrlGenerator->generate('admin_user_edit', ['user_id' => $user->getId()]),
            ]);

        try {
            $this->mailer->send($message);
        } catch (TransportExceptionInterface $exception) {
            // the account exists: a mail server that does not answer must not stop the visitor
            $this->logger->error('The administrators were not told about a new user.', ['exception' => $exception]);
        }
    }
}
