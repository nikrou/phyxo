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

use App\Entity\User;
use App\Events\ActivationKeyEvent;
use App\Events\UserRegisteredEvent;
use App\Form\ForgotPasswordType;
use App\Form\PasswordResetType;
use App\Form\UserProfileType;
use App\Form\UserRegistrationType;
use App\Repository\UserRepository;
use App\Security\AppUserService;
use App\Security\LoginFormAuthenticator;
use App\Security\UserProvider;
use DateInterval;
use DateTime;
use Exception;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Form;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;
use Symfony\Component\Security\Http\Authentication\UserAuthenticatorInterface;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class SecurityController extends AbstractController
{
    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/identification', name: 'login')]
    public function login(
        AuthenticationUtils $authenticationUtils,
        CsrfTokenManagerInterface $csrfTokenManager,
        Request $request,
        Conf $conf,
        TranslatorInterface $translator,
        array $publicTemplates,
    ): Response {
        $tpl_params = [];

        $error = $authenticationUtils->getLastAuthenticationError();
        $last_username = $authenticationUtils->getLastUsername();

        $token = $csrfTokenManager->getToken('authenticate');

        $tpl_params = array_merge($tpl_params, [
            'login_route' => $this->generateUrl('login'),
            'password_route' => $this->generateUrl('forgot_password'),
            'last_username' => $last_username,
            'csrf_token' => $token,
            'errors' => $error instanceof AuthenticationException ? $translator->trans('Invalid credentials') : '',
        ]);

        if ($conf['authorize_remembering']) {
            $tpl_params['AUTHORIZE_REMEMBERING'] = true;
        }

        if ($conf['allow_user_registration']) {
            $tpl_params['register_route'] = $this->generateUrl('register');
        }

        $status_code = 200;
        if ($request->getSession()->has('_redirect')) {
            $request->getSession()->remove('_redirect');
            $status_code = 403;
            $tpl_params['errors'] = $translator->trans('You are not authorized to access the requested page');
        }

        return $this->render(sprintf('%s.html.twig', $publicTemplates['login']), $tpl_params, new Response('', $status_code));
    }

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/register', name: 'register')]
    public function register(
        Request $request,
        AppUserService $appUserService,
        UserPasswordHasherInterface $passwordHasher,
        UserAuthenticatorInterface $userAuthenticator,
        LoginFormAuthenticator $loginFormAuthenticator,
        Conf $conf,
        EventDispatcherInterface $dispatcher,
        array $publicTemplates,
    ): Response {
        if (!$conf['allow_user_registration']) {
            throw $this->createNotFoundException('Registration is disabled.');
        }

        $tpl_params = [];
        $form = $this->createForm(UserRegistrationType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $userModel = $form->getData();

            $user = new User();
            $user->setUsername($userModel->getUsername());
            $user->setPassword($passwordHasher->hashPassword($user, $userModel->getPassword()));
            $user->setMailAddress($userModel->getMailAddress());
            $user->addRole('ROLE_NORMAL');

            try {
                $appUserService->register($user);
                $dispatcher->dispatch(new UserRegisteredEvent($user));

                return $userAuthenticator->authenticateUser($user, $loginFormAuthenticator, $request);
            } catch (Exception $e) {
                $tpl_params['errors'] = $e->getMessage();
            }
        }

        $tpl_params['form'] = $form->createView();

        return $this->render(sprintf('%s.html.twig', $publicTemplates['register']), $tpl_params);
    }

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/profile', name: 'profile')]
    public function profile(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        AppUserService $appUserService,
        TranslatorInterface $translator,
        Conf $conf,
        array $publicTemplates,
    ): Response {
        $tpl_params = [];
        /** @var Form $form */
        $form = $this->createForm(UserProfileType::class, $appUserService->getUser(), [
            UserProfileType::WITH_PREFERENCES_OPTION => $conf['allow_user_customization'],
            UserProfileType::RESET_BUTTON => $conf['allow_user_customization'],
        ]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $clickedButton = $form->getClickedButton();
            if ($clickedButton instanceof FormInterface && $clickedButton->getName() === 'resetToDefault') {
                $guestUser = $appUserService->getDefaultUser();
                $appUserService->getUser()->getUserInfos()->fromArray($guestUser->getUserInfos()->toArray());
                $userRepository->updateUser($appUserService->getUser());
                $request->getSession()->set('_theme', $guestUser->getTheme());

                $this->addFlash('info', $translator->trans('User settings are now the default ones'));
            } else {
                $user = $form->getData();
                if (!is_null($user->getPlainPassword())) {
                    $user->setPassword($passwordHasher->hashPassword($user, $user->getPlainPassword()));
                }

                $userRepository->updateUser($user);
                $request->getSession()->set('_theme', $user->getTheme());

                $this->addFlash('info', $translator->trans('User settings have been updated'));
            }

            return $this->redirectToRoute('profile');
        }

        $tpl_params['form'] = $form->createView();

        return $this->render(sprintf('%s.html.twig', $publicTemplates['profile']), $tpl_params);
    }

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/password', name: 'forgot_password')]
    public function forgotPassword(
        Request $request,
        AppUserService $appUserService,
        UserRepository $userRepository,
        EventDispatcherInterface $dispatcher,
        TranslatorInterface $translator,
        array $publicTemplates,
    ): Response {
        $tpl_params = [];
        $form = $this->createForm(ForgotPasswordType::class);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $user = $form->getData();

            if ($user instanceof User && !is_null($user->getMailAddress())) {
                $activation_key = $appUserService->generateActivationKey();
                $user->getUserInfos()->setActivationKey($activation_key);
                $user->getUserInfos()->setActivationKeyExpire(new DateTime()->add(new DateInterval('PT1H')));
                $userRepository->updateUser($user);

                $dispatcher->dispatch(new ActivationKeyEvent($activation_key, $user));
            }

            // the same answer in all cases: it must not tell whether the account exists
            $this->addFlash('info', $translator->trans('If this account has an email address, a confirmation link has been sent to it'));
        }

        $tpl_params['form'] = $form->createView();

        return $this->render(sprintf('%s.html.twig', $publicTemplates['forgot_password']), $tpl_params);
    }

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route('/password/{activation_key}', name: 'reset_password')]
    public function resetPassword(
        Request $request,
        string $activation_key,
        UserPasswordHasherInterface $passwordHasher,
        UserProvider $userProvider,
        TranslatorInterface $translator,
        UserRepository $userRepository,
        array $publicTemplates,
    ): Response {
        try {
            $tpl_params = [];

            $user = $userProvider->loadByActivationKey($activation_key);

            $form = $this->createForm(PasswordResetType::class);
            $form->handleRequest($request);

            if ($form->isSubmitted() && $form->isValid()) {
                $data = $form->getData();
                $user->setPassword($passwordHasher->hashPassword($user, $data->getNewPassword()));
                $user->getUserInfos()->setActivationKey(null);
                $user->getUserInfos()->setActivationKeyExpire(null);
                $userRepository->updateUser($user);

                $this->addFlash('info', $translator->trans('Your password has been updated'));
            } else {
                $tpl_params['form'] = $form->createView();
            }
        } catch (Exception) {
            $this->addFlash('error', 'Activation key does not exist');
        }

        return $this->render(sprintf('%s.html.twig', $publicTemplates['reset_password']), $tpl_params);
    }

    #[Route('/logout', name: 'logout')]
    public function logout(): void
    {
    }
}
