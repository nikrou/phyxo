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

use App\DataMapper\AlbumMapper;
use App\DataMapper\UserMapper;
use App\Entity\Group;
use App\Repository\GroupRepository;
use App\Services\AlbumPermissionManager;
use Phyxo\TabSheet\TabSheet;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class AdminGroupsController extends AbstractController
{
    private const string CSRF_TOKEN_ID = 'admin_groups';

    private TranslatorInterface $translator;

    public function setTabsheet(string $section = 'list', int $group_id = 0): TabSheet
    {
        $tabsheet = new TabSheet();
        $tabsheet->add('list', $this->translator->trans('Groups', [], 'admin'), $this->generateUrl('admin_groups'), 'fa-group');
        $tabsheet->add('perm', $this->translator->trans('Permissions', [], 'admin'), $group_id !== 0 ? $this->generateUrl('admin_groups_permissions', ['group_id' => $group_id]) : '', 'fa-lock');
        $tabsheet->select($section);

        return $tabsheet;
    }

    #[Route('/admin/groups', name: 'admin_groups')]
    public function list(Request $request, TranslatorInterface $translator, GroupRepository $groupRepository, CsrfTokenManagerInterface $tokenManager): Response
    {
        $tpl_params = [];
        $this->translator = $translator;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_csrf_token'))) {
                $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

                return $this->redirectToRoute('admin_groups');
            }

            if ($groupname = $request->request->getString('groupname')) {
                if ($groupRepository->isGroupNameExists($groupname)) {
                    $this->addFlash('error', $translator->trans('This name is already used by another group.', [], 'admin'));
                } else {
                    $group = new Group();
                    $group->setName($groupname);
                    $groupRepository->addOrUpdateGroup($group);

                    $this->addFlash('success', $translator->trans('group "{group}" added', ['group' => $groupname], 'admin'));
                }
            } else {
                $this->addFlash('error', $translator->trans('The name of a group must not be empty.', [], 'admin'));
            }

            return $this->redirectToRoute('admin_groups');
        }

        $groups = [];
        foreach ($groupRepository->findUsersInGroups() as $group) {
            $groups[$group->getId()] = [
                'MEMBERS' => $group->getUsers(),
                'ID' => $group->getId(),
                'NAME' => $group->getName(),
                'IS_DEFAULT' => $group->isDefault(),
                'U_PERM' => $this->generateUrl('admin_groups_permissions', ['group_id' => $group->getId()]),
            ];
        }

        $tpl_params['groups'] = $groups;

        $tpl_params['csrf_token'] = $tokenManager->getToken(self::CSRF_TOKEN_ID);
        $tpl_params['U_PAGE'] = $this->generateUrl('admin_groups');
        $tpl_params['F_ACTION_MERGE'] = $this->generateUrl('admin_groups_action', ['action' => 'merge']);
        $tpl_params['F_ACTION_DUPLICATE'] = $this->generateUrl('admin_groups_action', ['action' => 'duplicate']);
        $tpl_params['F_ACTION_DELETE'] = $this->generateUrl('admin_groups_action', ['action' => 'delete']);
        $tpl_params['F_ACTION_RENAME'] = $this->generateUrl('admin_groups_action', ['action' => 'rename']);
        $tpl_params['F_ACTION_TOGGLE_DEFAULT'] = $this->generateUrl('admin_groups_action', ['action' => 'toggle_default']);
        $tpl_params['PAGE_TITLE'] = $translator->trans('Groups', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('list');

        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_groups');

        return $this->render('groups_list.html.twig', $tpl_params);
    }

    #[Route('/admin/groups/{group_id}/permissions', name: 'admin_groups_permissions', requirements: ['group_id' => '\d+'])]
    public function permissions(
        Request $request,
        int $group_id,
        AlbumMapper $albumMapper,
        AlbumPermissionManager $albumPermissionManager,
        TranslatorInterface $translator,
        GroupRepository $groupRepository,
        CsrfTokenManagerInterface $tokenManager,
    ): Response {
        $tpl_params = [];
        $this->translator = $translator;

        if ($request->isMethod('POST')) {
            if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_csrf_token'))) {
                $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

                return $this->redirectToRoute('admin_groups_permissions', ['group_id' => $group_id]);
            }

            $group = $groupRepository->find($group_id);

            if ($group instanceof Group && $request->request->has('falsify') && $request->request->has('cat_true')) {
                foreach ($albumMapper->getRepository()->findBy(['id' => $request->request->all('cat_true')]) as $album) {
                    $albumPermissionManager->revoke($album, [], [$group]);
                }
            } elseif ($group instanceof Group && $request->request->has('trueify') && $request->request->has('cat_false')) {
                foreach ($albumMapper->getRepository()->findBy(['id' => $request->request->all('cat_false')]) as $album) {
                    $albumPermissionManager->grant($album, [], [$group]);
                }
            }
        }

        $groupname = '';
        $group = $groupRepository->find($group_id);
        if (!is_null($group)) {
            $groupname = $group->getName();
        }

        $tpl_params['csrf_token'] = $tokenManager->getToken(self::CSRF_TOKEN_ID);
        $tpl_params['TITLE'] = $translator->trans('Manage permissions for group "{group}"', ['group' => $groupname], 'admin');
        $tpl_params['L_CAT_OPTIONS_TRUE'] = $translator->trans('Authorized', [], 'admin');
        $tpl_params['L_CAT_OPTIONS_FALSE'] = $translator->trans('Forbidden', [], 'admin');
        $tpl_params['F_ACTION'] = $this->generateUrl('admin_groups_permissions', ['group_id' => $group_id]);

        // only private categories are listed
        $albums = [];
        $authorized_ids = [];
        foreach ($albumMapper->getRepository()->findPrivateWithGroupAccess($group_id) as $album) {
            $albums[] = $album;
            $authorized_ids[] = $album->getId();
        }

        $tpl_params = array_merge($tpl_params, $albumMapper->displaySelectAlbumsWrapper($albums, [], 'category_option_true'));

        $albums = [];
        foreach ($albumMapper->getRepository()->findUnauthorized($authorized_ids) as $album) {
            $albums[] = $album;
        }

        $tpl_params = array_merge($tpl_params, $albumMapper->displaySelectAlbumsWrapper($albums, [], 'category_option_false'));

        $tpl_params['U_PAGE'] = $this->generateUrl('admin_groups');
        $tpl_params['PAGE_TITLE'] = $translator->trans('Groups', [], 'admin');
        $tpl_params['tabsheet'] = $this->setTabsheet('perm', $group_id);

        $tpl_params['ACTIVE_MENU'] = $this->generateUrl('admin_groups');

        return $this->render('groups_perm.html.twig', $tpl_params);
    }

    #[Route('/admin/groups/{action}', name: 'admin_groups_action', defaults: ['action' => null], requirements: ['action' => 'rename|duplicate|merge|delete|toggle_default'], methods: ['POST'])]
    public function action(Request $request, GroupRepository $groupRepository, UserMapper $userMapper, TranslatorInterface $translator, ?string $action = null): Response
    {
        if (!$this->isCsrfTokenValid(self::CSRF_TOKEN_ID, $request->request->getString('_csrf_token'))) {
            $this->addFlash('error', $translator->trans('Invalid security token, please try again', [], 'admin'));

            return $this->redirectToRoute('admin_groups');
        }

        $group_selection = $request->request->all('group_selection');
        if ($group_selection === []) {
            $this->addFlash('error', $translator->trans('Select at least one group', [], 'admin'));

            return $this->redirectToRoute('admin_groups');
        }

        if ($action === 'rename') {
            $groups = [];
            $group_names = [];
            foreach ($groupRepository->findAll() as $group) {
                $groups[$group->getId()] = $group;
                $group_names[] = $group->getName();
            }

            foreach ($group_selection as $group_id) {
                if (in_array($request->request->get('rename_' . $group_id), $group_names)) {
                    $this->addFlash('error', $request->request->get('rename_' . $group_id) . ' | ' . $translator->trans('This name is already used by another group.', [], 'admin'));
                } elseif ($rename_group = $request->request->getString('rename_' . $group_id)) {
                    $group = $groups[$group_id];
                    $group->setName($rename_group);
                    $groupRepository->addOrUpdateGroup($group);
                }
            }

            return $this->redirectToRoute('admin_groups');
        } elseif ($action === 'delete' && $request->request->get('confirm_deletion')) {
            $groupRepository->deleteByGroupIds($group_selection);
            $userMapper->invalidateUserCache();

            $this->addFlash('success', $translator->trans('group(s) deleted', [], 'admin'));

            return $this->redirectToRoute('admin_groups');
        } elseif ($action === 'merge' && count($group_selection) > 1) {
            if ($groupRepository->isGroupNameExists($request->request->getString('merge'))) {
                $this->addFlash('error', $translator->trans('This name is already used by another group.', [], 'admin'));

                return $this->redirectToRoute('admin_groups');
            }

            $group = new Group();
            $group->setName($request->request->getString('merge'));

            foreach ($groupRepository->findBy(['id' => $group_selection]) as $group_to_merge) {
                if ($group_to_merge->getUsers()->count() > 0) {
                    foreach ($group_to_merge->getUsers() as $user) {
                        $group->addUser($user);
                    }
                }

                if (count($group_to_merge->getGroupAccess()) > 0) {
                    foreach ($group_to_merge->getGroupAccess() as $album) {
                        $group->addGroupAccess($album);
                    }
                }
            }

            $group_id = $groupRepository->addOrUpdateGroup($group);
            $groupRepository->deleteByGroupIds($group_selection);
            $userMapper->invalidateUserCache();

            $this->addFlash('success', $translator->trans('group "{group}" added', ['group' => $request->request->getString('merge')], 'admin'));

            return $this->redirectToRoute('admin_groups');
        } elseif ($action === 'duplicate') {
            // @TODO: avoid query in loop
            foreach ($group_selection as $group) {
                if (!$request->request->getString('duplicate_' . $group)) {
                    break;
                }

                if ($groupRepository->isGroupNameExists($request->request->getString('duplicate_' . $group))) {
                    $this->addFlash('error', $translator->trans('This name is already used by another group.', [], 'admin'));
                    break;
                }

                $group_to_duplicate = $groupRepository->find($group);
                $new_group = new Group();
                $new_group->setName($request->request->getString('duplicate_' . $group));
                $new_group->setIsDefault($group_to_duplicate->isDefault());
                foreach ($group_to_duplicate->getUsers() as $user) {
                    $new_group->addUser($user);
                }

                foreach ($group_to_duplicate->getGroupAccess() as $album) {
                    $new_group->addGroupAccess($album);
                }

                $group_id = $groupRepository->addOrUpdateGroup($new_group);
                $userMapper->invalidateUserCache();

                $this->addFlash('success', $translator->trans('group "{group}" added', ['group' => $request->request->get('duplicate_' . $group)], 'admin'));

                return $this->redirectToRoute('admin_groups');
            }
        } elseif ($action === 'toggle_default') {
            $groupRepository->toggleIsDefault($group_selection);

            $this->addFlash('success', $translator->trans('groups "{groups}" updated', ['groups' => implode(', ', $group_selection)], 'admin'));

            return $this->redirectToRoute('admin_groups');
        }

        return $this->redirectToRoute('admin_groups');
    }
}
