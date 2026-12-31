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

use App\DataMapper\UserMapper;
use App\Form\CommentsConfigurationType;
use App\Form\DisplayConfigurationType;
use App\Form\GeneralConfigurationType;
use App\Form\SizesConfigurationType;
use App\Form\UserInfosType;
use App\Form\WatermarkConfigurationType;
use App\Repository\UserInfosRepository;
use App\Services\PhotoSizesSettings;
use App\Services\WatermarkFiles;
use App\Services\WatermarkSettings;
use Phyxo\Conf;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Form\FormError;
use Symfony\Component\HttpFoundation\File\Exception\FileException;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminConfigurationController extends AbstractController
{
    public const string CSRF_TOKEN_ID = 'admin_configuration';

    public function __construct(private readonly TranslatorInterface $translator)
    {
    }

    #[Route('/admin/configuration', name: 'admin_configuration_general')]
    public function generalConfiguration(Request $request, Conf $conf): Response
    {
        $form = $this->createForm(GeneralConfigurationType::class, $conf);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($form->getData() as $confKey => $confParam) {
                $conf->addOrUpdateParam($confKey, $confParam['value'], $confParam['type']);
            }

            $this->addFlash('success', $this->translator->trans('Your configuration settings have been updated', [], 'admin'));

            return $this->redirectToRoute('admin_configuration_general');
        }

        return $this->render('configuration_general.html.twig', [
            'ACTIVE_MENU' => $this->generateUrl('admin_configuration_general'),
            'form' => $form,
        ]);
    }

    #[Route('/admin/configuration/watermark', name: 'admin_configuration_watermark')]
    public function watermarkConfiguration(Request $request, WatermarkSettings $watermarkSettings): Response
    {
        $form = $this->createForm(WatermarkConfigurationType::class, $watermarkSettings->load());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            try {
                $watermarkSettings->save($form->getData());
                $this->addFlash('success', $this->translator->trans('Your configuration settings have been updated', [], 'admin'));

                return $this->redirectToRoute('admin_configuration_watermark');
            } catch (IOException|FileException) {
                $message = $this->translator->trans('Add write access to the "{directory}" directory', ['directory' => 'upload/watermarks'], 'admin');
                $form->get('image')->get('new_file')->addError(new FormError($message));
            }
        }

        return $this->render('configuration_watermark.html.twig', [
            'ACTIVE_MENU' => $this->generateUrl('admin_configuration_watermark'),
            'form' => $form,
        ]);
    }

    #[Route('/admin/configuration/watermark/image/{file}', name: 'admin_configuration_watermark_image', requirements: ['file' => '.+'], methods: ['GET'])]
    public function watermarkImage(WatermarkFiles $watermarkFiles, string $file): Response
    {
        $path = $watermarkFiles->getPath($file);
        if ($path === null) {
            throw $this->createNotFoundException();
        }

        return $this->file($path, null, ResponseHeaderBag::DISPOSITION_INLINE);
    }

    #[Route('/admin/configuration/sizes', name: 'admin_configuration_sizes')]
    public function sizesConfiguration(Request $request, PhotoSizesSettings $photoSizesSettings): Response
    {
        $form = $this->createForm(SizesConfigurationType::class, $photoSizesSettings->load());
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $photoSizesSettings->save($form->getData());
            $this->addFlash('success', $this->translator->trans('Your configuration settings have been updated', [], 'admin'));

            return $this->redirectToRoute('admin_configuration_sizes');
        }

        return $this->render('configuration_sizes.html.twig', [
            'ACTIVE_MENU' => $this->generateUrl('admin_configuration_sizes'),
            'form' => $form,
        ]);
    }

    #[Route('/admin/configuration/sizes/restore', 'admin_configuration_sizes_restore', methods: ['POST'])]
    public function sizeRestore(Request $request, PhotoSizesSettings $photoSizesSettings): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_configuration_sizes');
        }

        $photoSizesSettings->restoreDefaultSizes();
        $this->addFlash('success', $this->translator->trans('Your configuration settings have been saved', [], 'admin'));

        return $this->redirectToRoute('admin_configuration_sizes');
    }

    #[Route('/admin/configuration/comments', 'admin_configuration_comments')]
    public function commentsConfiguration(Request $request, Conf $conf, TranslatorInterface $translator): Response
    {
        $tpl_params = [];
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_configuration_comments');

        $form = $this->createForm(CommentsConfigurationType::class, $conf);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($form->getData() as $confKey => $confParam) {
                $conf->addOrUpdateParam($confKey, $confParam['value'], $confParam['type']);
            }

            $this->addFlash('success', $translator->trans('Your configuration settings have been updated', [], 'admin'));

            return $this->redirectToRoute('admin_configuration_comments');
        }

        $tpl_params['form'] = $form;

        return $this->render('configuration_comments.html.twig', $tpl_params);
    }

    #[Route('/admin/configuration/display', 'admin_configuration_display')]
    public function displayConfiguration(Request $request, Conf $conf, TranslatorInterface $translator): Response
    {
        $tpl_params = [];
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_configuration_display');

        $form = $this->createForm(DisplayConfigurationType::class, $conf);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            foreach ($form->getData() as $confKey => $confParam) {
                $conf->addOrUpdateParam($confKey, $confParam['value'], $confParam['type']);
            }

            $this->addFlash('success', $translator->trans('Your configuration settings have been updated', [], 'admin'));

            return $this->redirectToRoute('admin_configuration_display');
        }

        $tpl_params['form'] = $form->createView();

        return $this->render('configuration_display.html.twig', $tpl_params);
    }

    #[Route('/admin/configuration/default', 'admin_configuration_default')]
    public function defaultConfiguration(Request $request, UserMapper $userMapper, UserInfosRepository $userInfosRepository, TranslatorInterface $translator): Response
    {
        $tpl_params = [];
        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_configuration_default');

        $form = $this->createForm(UserInfosType::class, $userMapper->getDefaultUser()->getUserInfos(), [UserInfosType::WITH_SWITCHES_OPTION => true]);
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            $userInfos = $form->getData();
            $userInfosRepository->updateInfos($userInfos);

            $this->addFlash('info', $translator->trans('Guest user settings have been updated', [], 'admin'));

            return $this->redirectToRoute('admin_configuration_default');
        }

        $tpl_params['form'] = $form->createView();

        return $this->render('configuration_default.html.twig', $tpl_params);
    }
}
