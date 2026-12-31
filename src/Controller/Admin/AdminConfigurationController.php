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
use App\Enum\ConfEnum;
use App\Enum\ImageSizeType;
use App\Form\CommentsConfigurationType;
use App\Form\DisplayConfigurationType;
use App\Form\GeneralConfigurationType;
use App\Form\UserInfosType;
use App\Repository\UserInfosRepository;
use App\Services\DerivativeService;
use Exception;
use Phyxo\Conf;
use Phyxo\Functions\Utils;
use Phyxo\Image\DerivativeParams;
use Phyxo\Image\ImageStandardParams;
use Phyxo\Image\SizingParams;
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

    /** @var array<string> */
    private array $sizes_checkboxes = ['original_resize'];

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

    #[Route('/admin/configuration/{section}', name: 'admin_configuration', requirements: ['section' => 'sizes|watermark'])]
    public function index(
        string $section,
        Conf $conf,
        ParameterBagInterface $params,
        ImageStandardParams $image_std_params,
    ): Response {
        $tpl_params = [];

        $tpl_params['U_PAGE'] = $this->generateUrl('admin_configuration', ['section' => $section]);
        $tpl_params['F_ACTION'] = $this->generateUrl('admin_configuration_update', ['section' => $section]);
        $tpl_params['ACTIVE_MENU'] = $tpl_params['U_PAGE'];

        switch ($section) {
            case 'sizes':
                $tpl_params = array_merge($tpl_params, $this->sizesConfiguration($conf, $image_std_params));
                break;

            case 'watermark':
                $themesDir = $params->get('themes_dir');
                $uploadDir = $params->get('upload_dir');
                assert(is_string($themesDir) && is_string($uploadDir));
                $tpl_params = array_merge($tpl_params, $this->watermarkConfiguration($themesDir, $uploadDir, $image_std_params));
                break;

            default:
                break;
        }

        return $this->render('configuration_' . $section . '.html.twig', $tpl_params);
    }

    #[Route('/admin/configuration/sizes/restore', 'admin_configuration_sizes_restore', methods: ['POST'])]
    public function sizeRestore(Request $request, ImageStandardParams $image_std_params, Conf $conf, TranslatorInterface $translator, DerivativeService $derivativeService): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_configuration', ['section' => 'sizes']);
        }

        $image_std_params->setAndSave($image_std_params->getDefaultSizes());
        $derivativeService->clearCache(ImageSizeType::getAllTypes(), ImageSizeType::getAllTypes());
        $this->addFlash('success', $translator->trans('Your configuration settings have been saved', [], 'admin'));
        unset($conf['disabled_derivatives']);

        return $this->redirectToRoute('admin_configuration', ['section' => 'sizes']);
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
    protected function sizesConfiguration(Conf $conf, ImageStandardParams $image_std_params): array
    {
        $tpl_params = [];

        $tpl_params['sizes'] = [
            'original_resize_maxwidth' => $conf['original_resize_maxwidth'],
            'original_resize_maxheight' => $conf['original_resize_maxheight'],
            'original_resize_quality' => $conf['original_resize_quality'],
        ];

        foreach ($this->sizes_checkboxes as $checkbox) {
            $tpl_params['sizes'][$checkbox] = $conf[$checkbox];
        }

        // derivatives = multiple size
        $enabled = $image_std_params->getDefinedTypeMap();
        $disabled = empty($conf['disabled_derivatives']) ? [] : $conf['disabled_derivatives'];

        foreach (ImageSizeType::getAllTypes() as $imageType) {
            $tpl_var = [];
            $tpl_var['must_square'] = $imageType === ImageSizeType::SQUARE;
            $tpl_var['must_enable'] = $imageType === ImageSizeType::SQUARE || $imageType === ImageSizeType::THUMB || $imageType === $conf['derivative_default_size'];

            if (!empty($enabled[$imageType->value])) {
                $params = $enabled[$imageType->value];
                $tpl_var['enabled'] = true;
            } else {
                $tpl_var['enabled'] = false;
                $params = $disabled[$imageType->value];
            }

            if ($params) {
                [$tpl_var['w'], $tpl_var['h']] = $params->getSizing()->getIdealSize();
                if (($tpl_var['crop'] = round(100 * $params->getSizing()->getMaxCrop())) > 0) {
                    [$tpl_var['minw'], $tpl_var['minh']] = $params->getSizing()->getMinSize();
                } else {
                    $tpl_var['minw'] = $tpl_var['minh'] = '';
                }
            }

            $tpl_params['derivatives'][$imageType->value] = $tpl_var;
        }

        $tpl_params['resize_quality'] = $image_std_params->getQuality();

        $tpl_params['custom_derivatives'] = $image_std_params->getCustoms();

        return $tpl_params;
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

    #[Route('/admin/configuration/{section}/update', 'admin_configuration_update', methods: 'POST', requirements: ['section' => 'sizes|watermark'])]
    public function update(
        Request $request,
        string $section,
        Conf $conf,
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
            } elseif ($section === 'sizes') {
                // original resize
                $original_fields = [
                    'original_resize',
                    'original_resize_maxwidth',
                    'original_resize_maxheight',
                    'original_resize_quality',
                ];

                $updates = [];

                foreach ($original_fields as $field) {
                    $value = $request->request->get($field) ?? null;
                    $updates[$field] = $value;
                }

                $errors = [];
                foreach (self::saveUploadFormConfig($updates, $errors, $errors) as $update) {
                    $conf->addOrUpdateParam($update['param'], $update['value'], is_bool($update['value']) ? ConfEnum::BOOLEAN : ConfEnum::STRING);
                }

                if ($request->request->get('resize_quality') < 50 || $request->request->get('resize_quality') > 98) {
                    $this->addFlash('error', 'resize_quality [50..98]');
                    $error = true;
                }

                $pderivatives = $request->request->all('d');

                // step 1 - sanitize HTML input
                foreach ($pderivatives as $type => &$pderivative) {
                    if ($pderivative['must_square'] = ($type === ImageSizeType::SQUARE->value)) {
                        $pderivative['h'] = $pderivative['w'];
                        $pderivative['minh'] = $pderivative['minw'] = $pderivative['w'];
                        $pderivative['crop'] = 100;
                    }

                    $pderivative['must_enable'] = $type === ImageSizeType::SQUARE->value || $type === ImageSizeType::THUMB->value || $type === $conf['derivative_default_size'];
                    $pderivative['enabled'] = isset($pderivative['enabled']) || $pderivative['must_enable'];

                    if (isset($pderivative['crop'])) {
                        $pderivative['crop'] = 100;
                        $pderivative['minw'] = $pderivative['w'];
                        $pderivative['minh'] = $pderivative['h'];
                    } else {
                        $pderivative['crop'] = 0;
                        $pderivative['minw'] = null;
                        $pderivative['minh'] = null;
                    }
                }

                // otherwise the next loops write in the last size
                unset($pderivative);

                // step 2 - check validity
                $prev_w = 0;
                $prev_h = 0;
                foreach (ImageSizeType::getAllTypes() as $imageType) {
                    $pderivative = $pderivatives[$imageType->value];
                    if (!$pderivative['enabled']) {
                        continue;
                    }

                    if ($imageType === ImageSizeType::THUMB) {
                        $w = intval($pderivative['w']);
                        if ($w <= 0) {
                            $errors[$imageType->value]['w'] = '>0';
                        }

                        $h = intval($pderivative['h']);
                        if ($h <= 0) {
                            $errors[$imageType->value]['h'] = '>0';
                        }

                        if (max($w, $h) <= $prev_w) {
                            $errors[$imageType->value]['w'] = $errors[$imageType->value]['h'] = '>' . $prev_w;
                        }
                    } else {
                        $v = intval($pderivative['w']);
                        if ($v <= 0 || $v <= $prev_w) {
                            $errors[$imageType->value]['w'] = '>' . $prev_w;
                        }

                        $v = intval($pderivative['h']);
                        if ($v <= 0 || $v <= $prev_h) {
                            $errors[$imageType->value]['h'] = '>' . $prev_h;
                        }
                    }

                    if ($errors === []) {
                        $prev_w = intval($pderivative['w']);
                        $prev_h = intval($pderivative['h']);
                    }
                }

                // step 3 - save data
                if ($errors === []) {
                    $quality_changed = $image_std_params->getQuality() !== intval($request->request->get('resize_quality'));
                    $image_std_params->setQuality(intval($request->request->get('resize_quality')));

                    $enabled = $image_std_params->getDefinedTypeMap();
                    $disabled = empty($conf['disabled_derivatives']) ? [] : $conf['disabled_derivatives'];
                    $changed_types = [];

                    foreach (ImageSizeType::getAllTypes() as $imageType) {
                        $pderivative = $pderivatives[$imageType->value];

                        if ($pderivative['enabled']) {
                            $derivative_params = new SizingParams(
                                [intval($pderivative['w']), intval($pderivative['h'])],
                                round($pderivative['crop'] / 100, 2),
                                [intval($pderivative['minw']), intval($pderivative['minh'])]
                            );
                            $new_params = new DerivativeParams($derivative_params);
                            $image_std_params->applyWatermark($new_params);
                            if (isset($enabled[$imageType->value])) {
                                $old_params = $enabled[$imageType->value];
                                $same = true;
                                if (!DerivativeParams::sizeEquals($old_params->getSizing()->getIdealSize(), $new_params->getSizing()->getIdealSize())
                                    || $old_params->getSizing()->getMaxCrop() != $new_params->getSizing()->getMaxCrop()) {
                                    $same = false;
                                }

                                if ($same && $new_params->getSizing()->getMaxCrop() != 0
                                        && !DerivativeParams::sizeEquals($old_params->getSizing()->getMinSize(), $new_params->getSizing()->getMinSize())) {
                                    $same = false;
                                }

                                if (!$same) {
                                    $new_params->last_mod_time = time();
                                    $changed_types[] = $imageType;
                                } else {
                                    $new_params->last_mod_time = $old_params->last_mod_time;
                                }

                                $enabled[$imageType->value] = $new_params;
                            } else { // now enabled, before was disabled
                                $enabled[$imageType->value] = $new_params;
                                unset($disabled[$imageType->value]);
                            }
                        } elseif (isset($enabled[$imageType->value])) {
                            // disabled
                            // now disabled, before was enabled
                            $changed_types[] = $imageType;
                            $disabled[$imageType->value] = $enabled[$imageType->value];
                            unset($enabled[$imageType->value]);
                        }
                    }

                    $enabled_by = []; // keys ordered by all types
                    foreach (ImageSizeType::getAllTypes() as $imageType) {
                        if (isset($enabled[$imageType->value])) {
                            $enabled_by[$imageType->value] = $enabled[$imageType->value];
                        }
                    }

                    foreach (array_keys($image_std_params->getCustoms()) as $custom) {
                        if ($request->request->get('delete_custom_derivative_' . $custom)) {
                            $changed_types[] = $custom;
                            $image_std_params->unsetCustom($custom);
                        }
                    }

                    $image_std_params->setAndSave($enabled_by);
                    $conf->addOrUpdateParam('disabled_derivatives', $disabled, ConfEnum::BASE64);

                    if ($changed_types !== []) {
                        $derivativeService->clearCache($changed_types, ImageSizeType::getAllTypes());
                    }
                }
            }
        }

        return $this->redirectToRoute('admin_configuration', ['section' => $section]);
    }

    /**
     * @TODO: use symfony form
     *
     * @return array<string, array<string, mixed>>
     */
    public static function getUploadFormConfig(): array
    {
        return [
            'original_resize' => [
                'default' => false,
                'can_be_null' => false,
            ],

            'original_resize_maxwidth' => [
                'default' => 2000,
                'min' => 500,
                'max' => 20000,
                'pattern' => '/^\d+$/',
                'can_be_null' => false,
                'error_message' => 'The original maximum width must be a number between %d and %d',
            ],

            'original_resize_maxheight' => [
                'default' => 2000,
                'min' => 300,
                'max' => 20000,
                'pattern' => '/^\d+$/',
                'can_be_null' => false,
                'error_message' => 'The original maximum height must be a number between %d and %d',
            ],

            'original_resize_quality' => [
                'default' => 95,
                'min' => 50,
                'max' => 98,
                'pattern' => '/^\d+$/',
                'can_be_null' => false,
                'error_message' => 'The original image quality must be a number between %d and %d',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     * @param array<mixed>         $errors
     * @param array<string, mixed> $form_errors
     *
     * @return array<array<string, mixed>>
     */
    public static function saveUploadFormConfig(array $data, array &$errors = [], array &$form_errors = []): array
    {
        $upload_form_config = self::getUploadFormConfig();
        $updates = [];

        foreach ($data as $field => $value) {
            if (!isset($upload_form_config[$field])) {
                continue;
            }

            if (is_bool($upload_form_config[$field]['default'])) {
                $updates[] = [
                    'param' => $field,
                    'value' => isset($value),
                ];
            } elseif ($upload_form_config[$field]['can_be_null'] && empty($value)) {
                $updates[] = [
                    'param' => $field,
                    'value' => null,
                ];
            } else {
                $min = $upload_form_config[$field]['min'];
                $max = $upload_form_config[$field]['max'];
                $pattern = $upload_form_config[$field]['pattern'];

                if (preg_match($pattern, (string) $value) && $value >= $min && $value <= $max) {
                    $updates[] = [
                        'param' => $field,
                        'value' => $value,
                    ];
                } else {
                    $errors[] = sprintf(
                        $upload_form_config[$field]['error_message'],
                        $min,
                        $max
                    );

                    $form_errors[$field] = '[' . $min . ' .. ' . $max . ']';
                }
            }
        }

        if (count($errors) == 0) {
            return $updates;
        }

        return [];
    }
}
