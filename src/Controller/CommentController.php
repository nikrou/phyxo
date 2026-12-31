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
use App\Entity\Comment;
use App\Enum\ImageSizeType;
use App\Enum\PictureSectionType;
use App\Form\CommentFilterType;
use App\Form\DeleteCommentType;
use App\Form\EditCommentType;
use App\Form\Model\CommentFilterModel;
use App\Form\ValidateCommentType;
use App\Repository\CommentRepository;
use App\Repository\Criteria\VisibleImageCriteria;
use App\Security\AppUserService;
use Phyxo\Conf;
use Phyxo\Image\ImageStandardParams;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\RouterInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

class CommentController extends AbstractController
{
    use ThumbnailsControllerTrait;

    /**
     * @param array<string, string> $publicTemplates
     */
    #[Route(
        '/comments/{start}',
        name: 'comments',
        defaults: ['start' => 0],
        requirements: ['start' => '\d+']
    )]
    #[Route(
        '/comments/{start}/edit/{comment_id}',
        name: 'comment_edit',
        defaults: ['start' => 0],
        requirements: ['start' => '\d+']
    )]
    public function index(
        Request $request,
        RouterInterface $router,
        Conf $conf,
        ImageStandardParams $image_std_params,
        TranslatorInterface $translator,
        CommentRepository $commentRepository,
        AppUserService $appUserService,
        AlbumMapper $albumMapper,
        array $publicTemplates,
        ?int $comment_id = null,
        int $start = 0,
    ): Response {
        $tpl_params = [];
        $tpl_params['PAGE_TITLE'] = $translator->trans('User comments');

        $filterParams = new CommentFilterModel();
        $filterParams->fromArray(
            [
                'items_number' => $conf['comments_page_nb_comments'],
                'sort_order' => 'DESC',
                'sort_by' => 'date',
                'since' => null,
                'album' => null,
                'author' => null,
                'keyword' => null,
            ]
        );
        $queryParams = $request->query->all();
        if (isset($queryParams['album'])) {
            $queryParams['album'] = $albumMapper->getRepository()->find($queryParams['album']);
        }

        $filterParams->fromArray($queryParams);
        $filterParams->setPage($start);

        $commentFilterForm = $this->createForm(CommentFilterType::class, $filterParams, ['csrf_protection' => false]);
        $commentFilterForm->handleRequest($request);

        if ($commentFilterForm->isSubmitted() && $commentFilterForm->isValid()) {
            $filterParams = $commentFilterForm->getData();
            $filterParams->setPage(0);
        }

        $imageAccess = VisibleImageCriteria::forUser($appUserService->getUser());

        if ($filterParams->getAlbum()) {
            $filterParams->setAlbums($albumMapper->getRepository()->getSubcatIds([$filterParams->getAlbum()->getId()]));
        }

        $tpl_params['comment_filter_form'] = $commentFilterForm->createView();

        $comment_route = 'comments';
        if ($start > 0) {
            $comment_route .= '__start';
        }

        $redirectRoute = $this->generateUrl($comment_route, array_merge(['start' => $start], $filterParams->toQueryParams()));

        $numberOfComments = $commentRepository->getLastComments($imageAccess, $filterParams->toArray(), 0, 0, $count_only = true);
        assert(!is_array($numberOfComments));
        $comments = $commentRepository->getLastComments(
            $imageAccess,
            $filterParams->toArray(),
            $filterParams->getPage(),
            $filterParams->getItemsNumber(),
            $count_only = false
        );
        assert(is_array($comments));
        foreach ($comments as $comment) {
            $imageAlbum = $comment->getImage()->getImageAlbums()->first();
            assert($imageAlbum !== false);
            $tpl_comment = [];
            $tpl_comment['comment'] = $comment;
            $tpl_comment['image_url'] = $this->generateUrl(
                'picture',
                [
                    'image_id' => $comment->getImage()->getId(),
                    'element_id' => $imageAlbum->getAlbum()->getId(),
                    'section' => PictureSectionType::ALBUM->value,
                ]
            );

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

            $tpl_comment['IN_EDIT'] = false;

            if ($appUserService->canManageComment('edit', $comment->getUser()->getId())) {
                if ($comment_id == $comment->getId()) {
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
                    $tpl_comment['U_CANCEL'] = $this->generateUrl($comment_route, array_merge(['start' => $start], $filterParams->toQueryParams()));
                }

                $tpl_comment['U_EDIT'] = $this->generateUrl('comment_edit', array_merge(
                    ['_fragment' => 'comment-' . $comment->getId(), 'start' => $start, 'comment_id' => $comment->getId()],
                    $filterParams->toQueryParams()
                ));
            }

            $tpl_params['comments'][] = $tpl_comment;
        }

        $tpl_params['navbar'] = $this->defineNavigation(
            $router,
            'comments',
            $filterParams->toQueryParams(),
            $numberOfComments,
            $filterParams->getPage(),
            $filterParams->getItemsNumber(),
            $conf['paginate_pages_around']
        );

        $tpl_params['derivative_params'] = $image_std_params->getByType(ImageSizeType::THUMB);

        return $this->render(sprintf('%s.html.twig', $publicTemplates['comments']), $tpl_params);
    }

    #[Route('/comments/update/{comment_id}', name: 'comment_update', requirements: ['comment_id' => '\d+'])]
    public function updateComment(Request $request, int $comment_id, TranslatorInterface $translator, CommentMapper $commentMapper, CommentRepository $commentRepository, AppUserService $appUserService): Response
    {
        $comment = $this->denyUnlessCanManage('edit', $comment_id, $commentRepository, $appUserService);

        $editForm = $this->createForm(EditCommentType::class, $comment);
        $editForm->handleRequest($request);

        if ($editForm->isSubmitted() && $editForm->isValid()) {
            $commentMapper->editComment($comment);

            $this->addFlash('success', $translator->trans(
                $comment->isValidated() || $appUserService->isAdmin()
                    ? 'The comment has been updated'
                    : 'An administrator must authorize your comment before it is visible.'
            ));
        }

        return $this->redirect($editForm['redirect']->getData());
    }

    #[Route('/comments/validate/{comment_id}', name: 'comment_validate', requirements: ['comment_id' => '\d+'])]
    public function validateComment(Request $request, int $comment_id, TranslatorInterface $translator, CommentRepository $commentRepository, AppUserService $appUserService): Response
    {
        $this->denyUnlessCanManage('validate', $comment_id, $commentRepository, $appUserService);

        $validateForm = $this->createForm(ValidateCommentType::class, null, ['id' => $comment_id]);
        $validateForm->handleRequest($request);

        if ($validateForm->isSubmitted() && $validateForm->isValid()) {
            // the id sent with the form must be the one that was checked
            $commentRepository->validateUserComment([$comment_id]);

            $this->addFlash('success', $translator->trans('The comment has been validated'));
        }

        return $this->redirect($validateForm['redirect']->getData());
    }

    #[Route('/comments/delete/{comment_id}', name: 'comment_delete', requirements: ['comment_id' => '\d+'])]
    public function deleteComment(Request $request, int $comment_id, TranslatorInterface $translator, CommentMapper $commentMapper, CommentRepository $commentRepository, AppUserService $appUserService): Response
    {
        $comment = $this->denyUnlessCanManage('delete', $comment_id, $commentRepository, $appUserService);

        $deleteForm = $this->createForm(DeleteCommentType::class, null, ['id' => $comment_id]);
        $deleteForm->handleRequest($request);

        if ($deleteForm->isSubmitted() && $deleteForm->isValid()) {
            $commentMapper->deleteComment($comment);
            $this->addFlash('success', $translator->trans('The comment has been deleted'));
        }

        return $this->redirect($deleteForm['redirect']->getData());
    }

    /**
     * Only administrators, and authors when the gallery allows it, can change a comment.
     */
    private function denyUnlessCanManage(string $action, int $comment_id, CommentRepository $commentRepository, AppUserService $appUserService): Comment
    {
        $comment = $commentRepository->find($comment_id);
        if (is_null($comment)) {
            throw $this->createNotFoundException('Comment not found.');
        }

        if (!$appUserService->canManageComment($action, (int) $comment->getUser()?->getId())) {
            throw $this->createAccessDeniedException('You are not allowed to ' . $action . ' this comment.');
        }

        return $comment;
    }
}
