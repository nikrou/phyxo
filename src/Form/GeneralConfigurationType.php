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

use App\Entity\Album;
use App\Form\Model\GeneralConfigurationModel;
use App\Form\Transformer\ConfToGeneralConfigurationTransformer;
use Override;
use Phyxo\Conf;
use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\CallbackTransformer;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CollectionType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\TextType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Form\FormInterface;
use Symfony\Component\Form\FormView;
use Symfony\Component\OptionsResolver\OptionsResolver;
use Symfony\Component\Validator\Constraints\Count;
use Symfony\Component\Validator\Constraints\Email;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\NotBlank;
use Symfony\Component\Validator\Constraints\Positive;
use Symfony\Contracts\Translation\TranslatorInterface;

class GeneralConfigurationType extends AbstractType
{
    use CollapsibleSettingsTrait;

    private const array PHOTO_ORDERS = [
        'file ASC' => 'File name, A &rarr; Z',
        'file DESC' => 'File name, Z &rarr; A',
        'name ASC' => 'Photo title, A &rarr; Z',
        'name DESC' => 'Photo title, Z &rarr; A',
        'date_creation DESC' => 'Date created, new &rarr; old',
        'date_creation ASC' => 'Date created, old &rarr; new',
        'date_available DESC' => 'Date posted, new &rarr; old',
        'date_available ASC' => 'Date posted, old &rarr; new',
        'rating_score DESC' => 'Rating score, high &rarr; low',
        'rating_score ASC' => 'Rating score, low &rarr; high',
        'hit DESC' => 'Visits, high &rarr; low',
        'hit ASC' => 'Visits, low &rarr; high',
        'id ASC' => 'Numeric identifier, 1 &rarr; 9',
        'id DESC' => 'Numeric identifier, 9 &rarr; 1',
        'rank ASC' => 'Manual sort order',
    ];
    private const int MAX_PHOTO_ORDERS = 8;

    public function __construct(private readonly Conf $conf, private readonly TranslatorInterface $translator)
    {
    }

    #[Override]
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder->addModelTransformer(new ConfToGeneralConfigurationTransformer());

        $builder->add('gallery', FormGroupType::class, [
            'title' => 'Gallery',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('gallery_title', TextType::class, [
                    'label' => 'Gallery title',
                    'constraints' => [new NotBlank(), new Length(max: 255)],
                ]);
                if (!$this->conf['allow_html_descriptions']) {
                    $builder->get('gallery_title')->addModelTransformer(new CallbackTransformer(
                        static fn (?string $title): ?string => $title,
                        static fn (?string $title): string => strip_tags((string) $title),
                    ));
                }

                $builder->add('allow_html_descriptions', CheckboxType::class, ['label' => 'Allow HTML in the title of the gallery and in the descriptions', 'required' => false]);
            },
        ]);

        $builder->add('photos', FormGroupType::class, [
            'title' => 'Default photos order',
            'help' => 'The next criteria are used for the photos that the first one does not separate.',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('order_by', CollectionType::class, [
                    'label' => false,
                    'entry_type' => ChoiceType::class,
                    'entry_options' => [
                        'label' => false,
                        'required' => false,
                        'placeholder' => '---',
                        'choices' => $this->photoOrders(),
                        'choice_translation_domain' => false,
                        'attr' => ['aria-label' => 'Sort by'],
                    ],
                    'allow_add' => true,
                    'allow_delete' => true,
                    'delete_empty' => true,
                    'error_bubbling' => false,
                    'constraints' => [new Count(min: 1, max: self::MAX_PHOTO_ORDERS, minMessage: 'No order field selected')],
                ]);
            },
        ]);

        $builder->add('albums', FormGroupType::class, [
            'title' => 'New albums',
            'help' => 'The existing albums do not change.',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('newcat_default_status', ChoiceType::class, [
                    'label' => 'Access',
                    'choices' => ['Public' => Album::STATUS_PUBLIC, 'Private' => Album::STATUS_PRIVATE],
                ]);
                $builder->add('inheritance_by_default', CheckboxType::class, ['label' => 'Give a private album the permissions of its parent album', 'required' => false]);
                $builder->add('newcat_default_visible', CheckboxType::class, ['label' => 'Show new albums', 'required' => false, 'help' => 'Otherwise, a new album is locked: only the administrators see it.']);
                $builder->add('newcat_default_commentable', CheckboxType::class, ['label' => 'Allow comments in new albums', 'required' => false]);
            },
        ]);

        $builder->add('representatives', FormGroupType::class, [
            'title' => 'Album thumbnails',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('allow_random_representative', CheckboxType::class, ['label' => 'Use a random photo when no photo is chosen for the album', 'required' => false]);
            },
        ]);

        $builder->add('uploads', FormGroupType::class, [
            'title' => 'Added photos',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('upload_form_automatic_rotation', CheckboxType::class, ['label' => 'Rotate the resized photos according to the camera', 'required' => false]);
                $builder->add('upload_form_all_types', CheckboxType::class, [
                    'label' => 'Accept other files than photos',
                    'required' => false,
                    'help' => 'Accepted extensions: {extensions}',
                    'help_translation_parameters' => ['extensions' => implode(', ', array_unique(array_map(strtolower(...), $this->conf['file_ext'])))],
                ]);
                $builder->add('use_exif', CheckboxType::class, ['label' => 'Read the EXIF data (date, camera)', 'required' => false]);
                $builder->add('use_iptc', CheckboxType::class, ['label' => 'Read the IPTC data (title, author, tags)', 'required' => false]);
                $builder->add('allow_html_in_metadata', CheckboxType::class, ['label' => 'Keep the HTML found in this data', 'required' => false, 'help' => 'Only if you trust the origin of all the photos: this HTML is shown to the visitors.']);
            },
        ]);

        $builder->add('deletions', FormGroupType::class, [
            'title' => 'Deleted photos',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('never_delete_originals', CheckboxType::class, ['label' => 'Keep the original files on the server', 'required' => false, 'help' => 'The photos leave the gallery, but their files still use disk space.']);
            },
        ]);

        $builder->add('users', FormGroupType::class, [
            'title' => 'Users',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('guest_access', CheckboxType::class, ['label' => 'Allow visitors who are not signed in', 'required' => false, 'help' => 'Otherwise, only the login page is open: registration and forgotten passwords are closed too.']);
                $builder->add('authorize_remembering', CheckboxType::class, ['label' => 'Offer the automatic login', 'required' => false, 'help' => 'Users stay signed in for 30 days on their device, if they ask for it.']);
                $builder->add('allow_user_registration', CheckboxType::class, ['label' => 'Allow user registration', 'required' => false, 'attr' => $this->toggle('.registration-setting')]);
                $builder->add('email_admin_on_new_user', CheckboxType::class, ['label' => 'Email admins when a new user registers', 'required' => false, 'row_attr' => ['class' => 'registration-setting']]);
                $builder->add('obligatory_user_mail_address', CheckboxType::class, ['label' => 'Mail address is mandatory for registration', 'required' => false, 'row_attr' => ['class' => 'registration-setting']]);
                $builder->add('allow_user_customization', CheckboxType::class, ['label' => 'Allow user customization', 'required' => false]);
            },
        ]);

        $builder->add('rating', FormGroupType::class, [
            'title' => 'Rating',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('rate', CheckboxType::class, ['label' => 'Allow rating', 'required' => false, 'attr' => $this->toggle('#rating-by-guests')]);
                $builder->add('rate_anonymous', CheckboxType::class, ['label' => 'Rating by guests', 'required' => false, 'row_attr' => ['id' => 'rating-by-guests']]);
            },
        ]);

        $builder->add('history', FormGroupType::class, [
            'title' => 'History',
            'help' => 'Save the visits of:',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('history_guest', CheckboxType::class, ['label' => 'simple visitors', 'required' => false]);
                $builder->add('log', CheckboxType::class, ['label' => 'registered users', 'required' => false]);
                $builder->add('history_admin', CheckboxType::class, ['label' => 'administrators', 'required' => false]);
                $builder->add('nb_logs_page', IntegerType::class, ['label' => 'Number of lines per page in the history', 'constraints' => [new NotBlank(), new Positive()]]);
            },
        ]);

        $builder->add('mails', FormGroupType::class, [
            'title' => 'Emails',
            'fields' => function (FormBuilderInterface $builder): void {
                $builder->add('mail_theme', ChoiceType::class, ['label' => 'Mail theme', 'choices' => ['Clear' => 'clear', 'Dark' => 'dark']]);
                $builder->add('mail_sender_name', TextType::class, ['label' => 'Name of the sender', 'required' => false, 'constraints' => [new Length(max: 255)]]);
                $builder->add('mail_sender_email', EmailType::class, [
                    'label' => 'Address of the sender',
                    'required' => false,
                    'help' => 'Leave empty to use the address of the webmaster.',
                    'constraints' => [new Email(), new Length(max: 255)],
                ]);
            },
        ]);
    }

    #[Override]
    public function finishView(FormView $view, FormInterface $form, array $options): void
    {
        $registrationAllowed = $view['users']['allow_user_registration']->vars['checked'];
        $this->collapse($view['users']['email_admin_on_new_user'], $registrationAllowed);
        $this->collapse($view['users']['obligatory_user_mail_address'], $registrationAllowed);
        $this->collapse($view['rating']['rate_anonymous'], $view['rating']['rate']->vars['checked']);
    }

    #[Override]
    public function configureOptions(OptionsResolver $resolver): void
    {
        $resolver->setDefaults([
            'data_class' => GeneralConfigurationModel::class,
            'translation_domain' => 'admin',
            'attr' => [
                'novalidate' => 'novalidate',
            ],
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function photoOrders(): array
    {
        $orders = [];
        foreach (self::PHOTO_ORDERS as $order => $label) {
            $orders[html_entity_decode($this->translator->trans($label, [], 'admin'))] = $order;
        }

        return $orders;
    }
}
