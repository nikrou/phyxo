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

namespace App\Form;

use App\Form\Model\CommentsConfigurationModel;
use App\Form\Transformer\ConfToCommentsConfigurationTransformer;
use Override;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Component\Validator\Constraints\PositiveOrZero;
use Symfony\Component\Validator\Constraints\Range;

class CommentsConfigurationType extends AbstractType
{
    private const string SETTINGS_CLASS = 'comments-settings';

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new ConfToCommentsConfigurationTransformer());

        $builder->add('activation', FormGroupType::class, [
            'title' => 'Comments',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('activate_comments', CheckboxType::class, ['label' => 'Activate comments', 'required' => false, 'attr' => $this->toggle('.' . self::SETTINGS_CLASS)]);
            },
        ]);

        $builder->add('display', FormGroupType::class, [
            'title' => 'Display on the site',
            'help' => 'Lists of comments seen by the visitors.',
            'row_attr' => ['class' => self::SETTINGS_CLASS],
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('nb_comment_page', IntegerType::class, [
                    'label' => 'Number of comments per page',
                    'constraints' => [new NotBlank(), new Range(min: 5, max: 50)],
                ]);
                $builder->add('comments_order', ChoiceType::class, [
                    'label' => 'Default comments order',
                    'choices' => ['Show oldest comments first' => 'ASC', 'Show latest comments first' => 'DESC'],
                ]);
                $builder->add('comments_page_nb_comments', IntegerType::class, [
                    'label' => 'Number of comments per page in the list of all comments',
                    'constraints' => [new NotBlank(), new Positive()],
                ]);
            },
        ]);

        $builder->add('rules', FormGroupType::class, [
            'title' => 'Rules for new comments',
            'help' => 'Who can comment, and on what conditions.',
            'row_attr' => ['class' => self::SETTINGS_CLASS],
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('comments_forall', CheckboxType::class, ['label' => 'Comments for all', 'required' => false]);
                $builder->add('comments_validation', CheckboxType::class, ['label' => 'Validation', 'required' => false, 'attr' => $this->toggle('#notify-validation')]);
                $builder->add('comments_author_mandatory', CheckboxType::class, ['label' => 'Username is mandatory', 'required' => false]);
                $builder->add('comments_email_mandatory', CheckboxType::class, ['label' => 'Email address is mandatory', 'required' => false]);
                $builder->add('comments_enable_website', CheckboxType::class, ['label' => 'Allow users to add a link to their website', 'required' => false]);
                $builder->add('anti_flood_time', IntegerType::class, [
                    'label' => 'Minimum time between two comments of the same user, in seconds',
                    'help' => '0 to disable this limit',
                    'constraints' => [new NotBlank(), new PositiveOrZero()],
                ]);
            },
        ]);

        $builder->add('user_rights', FormGroupType::class, [
            'title' => 'Rights of the authors',
            'help' => 'On their own comments.',
            'row_attr' => ['class' => self::SETTINGS_CLASS],
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('user_can_edit_comment', CheckboxType::class, ['label' => 'Allow users to edit their own comments', 'required' => false, 'attr' => $this->toggle('#notify-edition')]);
                $builder->add('user_can_delete_comment', CheckboxType::class, ['label' => 'Allow users to delete their own comments', 'required' => false, 'attr' => $this->toggle('#notify-deletion')]);
            },
        ]);

        $builder->add('notifications', FormGroupType::class, [
            'title' => 'Notifications',
            'help' => 'An email to all the administrators when a comment is:',
            'row_attr' => ['class' => self::SETTINGS_CLASS],
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('email_admin_on_comment_validation', CheckboxType::class, ['label' => 'pending validation', 'required' => false, 'row_attr' => ['id' => 'notify-validation']]);
                $builder->add('email_admin_on_comment', CheckboxType::class, ['label' => 'added', 'required' => false]);
                $builder->add('email_admin_on_comment_edition', CheckboxType::class, ['label' => 'modified', 'required' => false, 'row_attr' => ['id' => 'notify-edition']]);
                $builder->add('email_admin_on_comment_deletion', CheckboxType::class, ['label' => 'deleted', 'required' => false, 'row_attr' => ['id' => 'notify-deletion']]);
            },
        ]);
    }

    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $activateComments = $view['activation']['activate_comments'];
        $commentsActive = $activateComments->vars['checked'];
        if ($form->isSubmitted() && !$form->isValid()) {
            // a field with an error must not be hidden, whatever the checkbox says
            $commentsActive = true;
            unset($activateComments->vars['attr']['data-bs-toggle']);
        }

        foreach (['display', 'rules', 'user_rights', 'notifications'] as $group) {
            $this->collapse($view[$group], $commentsActive);
        }

        $this->collapse($view['notifications']['email_admin_on_comment_validation'], $view['rules']['comments_validation']->vars['checked']);
        $this->collapse($view['notifications']['email_admin_on_comment_edition'], $view['user_rights']['user_can_edit_comment']->vars['checked']);
        $this->collapse($view['notifications']['email_admin_on_comment_deletion'], $view['user_rights']['user_can_delete_comment']->vars['checked']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => CommentsConfigurationModel::class,
            'translation_domain' => 'admin',
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function toggle(string $target): array
    {
        return ['data-bs-toggle' => 'collapse', 'data-bs-target' => $target];
    }

    private function collapse(FormView $view, bool $shown): void
    {
        $class = $view->vars['row_attr']['class'] ?? '';
        $view->vars['row_attr']['class'] = trim($class . ' mb-3 collapse' . ($shown ? ' show' : ''));
    }
}
