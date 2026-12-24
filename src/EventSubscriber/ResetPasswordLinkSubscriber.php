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
use App\Events\ActivationKeyEvent;
use Phyxo\Conf;
use Symfony\Bridge\Twig\Mime\TemplatedEmail;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class ResetPasswordLinkSubscriber implements EventSubscriberInterface
{
    private const string UNCONFIGURED_URI = 'http://localhost';

    public function __construct(
        private readonly MailerInterface $mailer,
        private readonly UserMapper $userMapper,
        private Conf $conf,
        private readonly RouterInterface $router,
        private readonly TranslatorInterface $translator,
        #[Autowire(env: 'DEFAULT_URI')]
        private readonly string $defaultUri,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            ActivationKeyEvent::class => 'onActivationKeyNotifiy',
        ];
    }

    public function onActivationKeyNotifiy(ActivationKeyEvent $event): void
    {
        $webmaster = $this->userMapper->getWebmaster();
        $webmaster_address = new Address($webmaster->getMailAddress(), $webmaster->getUserIdentifier());

        $subject = '[' . $this->conf['gallery_title'] . '] ' . $this->translator->trans('Password Reset');

        $params = [
            'GALLERY_TITLE' => $this->conf['gallery_title'],
            'user' => $event->getUser(),
            'url' => $this->generateGalleryUrl('reset_password', ['activation_key' => $event->getActivationKey()]),
            'CONTACT_MAIL' => $webmaster->getMailAddress(),
            'GALLERY_URL' => $this->generateGalleryUrl('homepage'),
            'MAIL_TITLE' => $subject,
            'MAIL_THEME' => $this->conf['mail_theme'],
            'CONTENT_ENCODING' => 'utf-8',
        ];

        $message = new TemplatedEmail()
            ->subject($subject)
            ->to(new Address($event->getUser()->getMailAddress(), $event->getUser()->getUserIdentifier()))
            ->textTemplate('mail/text/reset_password.text.twig')
            ->htmlTemplate('mail/html/reset_password.html.twig')
            ->context($params);

        $message->from($webmaster_address);
        $message->replyTo($webmaster_address);

        $this->mailer->send($message);
    }

    /**
     * The host of the request is chosen by the visitor: a forged one would send the activation key to another site.
     *
     * @param array<string, string> $parameters
     */
    private function generateGalleryUrl(string $route, array $parameters = []): string
    {
        if ($this->defaultUri === self::UNCONFIGURED_URI) {
            return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        $requestContext = $this->router->getContext();
        $this->router->setContext(RequestContext::fromUri($this->defaultUri));

        try {
            return $this->router->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } finally {
            $this->router->setContext($requestContext);
        }
    }
}
