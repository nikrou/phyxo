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
use App\Enum\ImageSizeType;
use App\Form\CommentsConfigurationType;
use App\Form\DisplayConfigurationType;
use App\Form\GeneralConfigurationType;
use App\Form\SizesConfigurationType;
use App\Form\UserInfosType;
use App\Repository\UserInfosRepository;
use App\Services\DerivativeService;
use App\Services\PhotoSizesSettings;
use Exception;
use Phyxo\Conf;
use Phyxo\Functions\Utils;
use Phyxo\Image\ImageStandardParams;
use Phyxo\Image\WatermarkParams;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\DependencyInjection\ParameterBag\ParameterBagInterface;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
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

    #[Route('/admin/configuration/{section}', name: 'admin_configuration', requirements: ['section' => 'watermark'])]
    public function index(string $section, ParameterBagInterface $params, ImageStandardParams $image_std_params): Response
    {
        $themesDir = $params->get('themes_dir');
        $uploadDir = $params->get('upload_dir');
        assert(is_string($themesDir) && is_string($uploadDir));

        return $this->render('configuration_watermark.html.twig', [
            'U_PAGE' => $this->generateUrl('admin_configuration', ['section' => $section]),
            'F_ACTION' => $this->generateUrl('admin_configuration_update', ['section' => $section]),
            'ACTIVE_MENU' => $this->generateUrl('admin_configuration', ['section' => $section]),
            ...$this->watermarkConfiguration($themesDir, $uploadDir, $image_std_params),
        ]);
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

    /**
     * @return array<string, mixed>
     */
    protected function watermarkConfiguration(string $themesDir, string $uploadDir, ImageStandardParams $image_std_params): array
    {
        $tpl_params = [];

        $watermark_files = [];

        foreach (glob($themesDir . '/*/watermarks/*.png') ?: [] as $file) {
            $watermark_files[] = 'themes' . substr($file, strlen($themesDir));
        }

        if (($glob = glob($uploadDir . '/watermarks/*.png')) !== false) {
            foreach ($glob as $file) {
                $watermark_files[] = 'upload' . substr($file, strlen($uploadDir));
            }
        }

        $watermark_filemap = ['' => '---'];
        foreach ($watermark_files as $file) {
            $display = basename($file);
            $watermark_filemap[$file] = $display;
        }

        $tpl_params['watermark_files'] = $watermark_filemap;

        $wm = $image_std_params->getWatermark();

        $position = 'custom';
        if ($wm->getXpos() == 0 && $wm->getYpos() == 0) {
            $position = 'topleft';
        }

        if ($wm->getXpos() == 100 && $wm->getYpos() == 0) {
            $position = 'topright';
        }

        if ($wm->getXpos() == 50 && $wm->getYpos() == 50) {
            $position = 'middle';
        }

        if ($wm->getXpos() == 0 && $wm->getYpos() == 100) {
            $position = 'bottomleft';
        }

        if ($wm->getXpos() == 100 && $wm->getYpos() == 100) {
            $position = 'bottomright';
        }

        if ($wm->getXrepeat() !== 0) {
            $position = 'custom';
        }

        $tpl_params['watermark'] = [
            'file' => $wm->getFile(),
            'minw' => $wm->getMinSize()[0],
            'minh' => $wm->getMinSize()[1],
            'xpos' => $wm->getXpos(),
            'ypos' => $wm->getYpos(),
            'xrepeat' => $wm->getXrepeat(),
            'opacity' => $wm->getOpacity(),
            'position' => $position,
        ];

        return $tpl_params;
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

    #[Route('/admin/configuration/{section}/update', 'admin_configuration_update', methods: 'POST', requirements: ['section' => 'watermark'])]
    public function update(
        Request $request,
        string $section,
        string $uploadDir,
        ImageStandardParams $image_std_params,
        DerivativeService $derivativeService,
    ): Response {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $this->translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_configuration', ['section' => $section]);
        }

        $error = false;

        if ($request->isMethod('POST')) {
            if ($section === 'watermark') {
                $watermark = ['file' => '', 'xpos' => 0, 'ypos' => 0, 'xrepeat' => 0, 'opacity' => 0, 'minh' => 0, 'minw' => 0];
                if ($request->files->get('watermarkImage')) {
                    $watermarkImage = $request->files->get('watermarkImage');

                    $imageSize = getimagesize($watermarkImage->getPathName());
                    if ($imageSize === false || $imageSize[2] !== IMAGETYPE_PNG) {
                        $this->addFlash('error', $this->translator->trans('Allowed file types: {type}.', ['type' => 'PNG'], 'admin'));
                        $error = true;
                    } else {
                        $watermarks_dir = $uploadDir . '/watermarks';

                        try {
                            $fs = new Filesystem();
                            $fs->mkdir($watermarks_dir);

                            $watermark_filename = Utils::getFilenameWithoutExtension($watermarkImage->getClientOriginalName()) . '.png';
                            $watermarkImage->move($watermarks_dir, $watermark_filename);
                            $watermark['file'] = 'upload/watermarks/' . $watermark_filename;
                        } catch (Exception) {
                            $this->addFlash('error', $this->translator->trans('Add write access to the "{directory}" directory', ['directory' => $watermarks_dir], 'admin'));
                            $error = true;
                        }
                    }
                } elseif ($request->request->all('watermark')['file']) {
                    $watermark['file'] = $request->request->all('watermark')['file'];
                } else {
                    $error = true;
                }

                if (!$error) {
                    if ($request->request->all('watermark')['position'] === 'topleft') {
                        $watermark['xpos'] = 0;
                        $watermark['ypos'] = 0;
                    } elseif ($request->request->all('watermark')['position'] === 'topright') {
                        $watermark['xpos'] = 100;
                        $watermark['ypos'] = 0;
                    } elseif ($request->request->all('watermark')['position'] === 'middle') {
                        $watermark['xpos'] = 50;
                        $watermark['ypos'] = 50;
                    } elseif ($request->request->all('watermark')['position'] === 'bottomleft') {
                        $watermark['xpos'] = 0;
                        $watermark['ypos'] = 100;
                    } elseif ($request->request->all('watermark')['position'] === 'bottomright') {
                        $watermark['xpos'] = 100;
                        $watermark['ypos'] = 100;
                    } elseif ($request->request->all('watermark')['position'] === 'custom') {
                        $xpos = intval($request->request->all('watermark')['xpos']);
                        $ypos = intval($request->request->all('watermark')['ypos']);
                        if ($xpos < 0 || $xpos > 100) {
                            $this->addFlash('error', 'xpos [0..100]');
                            $error = true;
                        } else {
                            $watermark['xpos'] = $xpos;
                        }

                        if ($ypos < 0 || $ypos > 100) {
                            $this->addFlash('error', 'ypos [0..100]');
                            $error = true;
                        } else {
                            $watermark['ypos'] = $ypos;
                        }
                    }

                    $opacity = intval($request->request->all('watermark')['opacity']);
                    if ($opacity <= 0 || $opacity > 100) {
                        $this->addFlash('error', 'opacity (0..100]');
                        $error = true;
                    } else {
                        $watermark['opacity'] = $opacity;
                    }

                    if ($request->request->all('watermark')['xrepeat']) {
                        $watermark['xrepeat'] = intval($request->request->all('watermark')['xrepeat']);
                    } else {
                        $watermark['xrepeat'] = 0;
                    }

                    if ($request->request->all('watermark')['minw']) {
                        $watermark['minw'] = intval($request->request->all('watermark')['minw']);
                    } else {
                        $watermark['minw'] = 500;
                    }

                    if ($request->request->all('watermark')['minh']) {
                        $watermark['minh'] = intval($request->request->all('watermark')['minh']);
                    } else {
                        $watermark['minh'] = 500;
                    }
                }

                if (!$error) {
                    $watermark_params = new WatermarkParams();
                    $watermark_params->setFile($watermark['file'])
                        ->setXpos($watermark['xpos'])
                        ->setYpos($watermark['ypos'])
                        ->setXrepeat($watermark['xrepeat'])
                        ->setOpacity($watermark['opacity']);
                    $watermark_params->setMinSize([$watermark['minw'], $watermark['minh']]);

                    $old_watermark = $image_std_params->getWatermark();
                    $watermark_changed = $watermark_params->getFile() !== $old_watermark->getFile()
                            || $watermark_params->getXpos() !== $old_watermark->getXpos()
                            || $watermark_params->getYpos() !== $old_watermark->getYpos()
                            || $watermark_params->getXrepeat() !== $old_watermark->getXrepeat()
                            || $watermark_params->getOpacity() !== $old_watermark->getOpacity();

                    // save the new watermark configuration
                    $image_std_params->setWatermark($watermark_params);

                    // do we have to regenerate the derivatives (and which types)?
                    $changed_types = [];

                    foreach ($image_std_params->getDefinedTypeMap() as $type => $params) {
                        $old_use_watermark = $params->use_watermark;
                        $image_std_params->applyWatermark($params);

                        $changed = $params->use_watermark != $old_use_watermark;
                        if (!$changed && $params->use_watermark) {
                            $changed = $watermark_changed;
                        }

                        if (!$changed && $params->use_watermark) {
                            // if thresholds change and before/after the threshold is lower than the corresponding derivative side -> some derivatives might switch the watermark
                            $changed |= $watermark_params->getMinSize()[0] != $old_watermark->getMinSize()[0]
                                    && ($watermark_params->getMinSize()[0] < $params->maxWidth() || $old_watermark->getMinSize()[0] < $params->maxWidth());
                            $changed |= $watermark_params->getMinSize()[1] != $old_watermark->getMinSize()[1]
                                    && ($watermark_params->getMinSize()[1] < $params->maxHeight() || $old_watermark->getMinSize()[1] < $params->maxHeight());
                        }

                        if ($changed) {
                            $params->last_mod_time = time();
                            $changed_types[] = ImageSizeType::from($type);
                        }
                    }

                    $image_std_params->save();

                    if ($changed_types !== []) {
                        $derivativeService->clearCache($changed_types, ImageSizeType::getAllTypes());
                    }

                    $this->addFlash('success', $this->translator->trans('Your configuration settings have been saved', [], 'admin'));
                }
            }
        }

        return $this->redirectToRoute('admin_configuration', ['section' => $section]);
    }
}
