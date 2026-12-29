<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\User;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\PasswordType;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Validator\Constraints\NotBlank;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Datagrid\DatagridInterface;
use Vivace\AdminBundle\Datagrid\DatagridMapper;
use Vivace\AdminBundle\Datagrid\ListMapper;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Show\ShowMapper;
use Vivace\AdminlteThemeBundle\Datagrid\FilterPosition;

/**
 * The staff who work in the admin, their roles and whether they try beta features (the group "pilot" of the feature
 * flags). Only the administrator sees it: the other roles have none of its ROLE_ADMIN_USER_* roles.
 *
 * @extends AbstractAdmin<User>
 */
final class UserAdmin extends AbstractAdmin
{
    public function __construct(
        private readonly UserPasswordHasherInterface $passwordHasher,
    ) {
        parent::__construct();
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY]    = 'fullName';
        $sortValues[DatagridInterface::SORT_ORDER] = 'ASC';
    }

    /**
     * The fields of the show page: by default, the export would hold every mapped field, the password hashes as well.
     */
    protected function configureExportFields(): array
    {
        return [
            'Name'       => 'fullName',
            'Username'   => 'username',
            'Email'      => 'email',
            'Roles'      => 'roleLabels',
            'Enabled'    => 'enabled',
            'Pilot'      => 'pilot',
            'Last login' => 'lastLoginAt',
        ];
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('fullName', null, ['label' => 'Name'])
            ->add('username')
            ->add('email', FieldDescriptionInterface::TYPE_EMAIL)
            ->add('roleLabels', FieldDescriptionInterface::TYPE_ARRAY, ['label' => 'Roles', 'template' => 'admin/user/list_roles.html.twig'])
            ->add('pilot', null, ['editable' => true])
            ->add('enabled', null, ['editable' => true])
            ->add('lastLoginAt', null, ['label' => 'Last login'])
            ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['show' => [], 'edit' => [], 'delete' => []]]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('fullName', null, ['label' => 'Name', FilterPosition::OPTION => FilterPosition::Column])
            ->add('username', null, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('pilot', null, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('enabled', null, [FilterPosition::OPTION => FilterPosition::Column]);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $creating = !$this->hasSubject() || null === $this->getSubject()->getId();

        $form
            ->with('Account', ['class' => 'col-lg-7'])
                ->add('fullName', null, ['label' => 'Name'])
                ->add('username', null, ['help' => 'The name to log in with.'])
                ->add('email', EmailType::class)
                ->add('plainPassword', PasswordType::class, [
                    'label'       => 'Password',
                    'required'    => $creating,
                    'constraints' => $creating ? [new NotBlank()] : [],
                    'help'        => $creating ? null : 'Leave it empty to keep the password.',
                ])
            ->end()
            ->with('Access', ['class' => 'col-lg-5'])
                ->add('assignedRoles', ChoiceType::class, [
                    'label'    => 'Roles',
                    'choices'  => User::ROLES,
                    'multiple' => true,
                    'expanded' => true,
                ])
                ->add('enabled', null, ['help' => 'Disabled users cannot log in.'])
                ->add('pilot', null, ['label' => 'Pilot', 'help' => 'Pilots try the beta features (feature flags of the group "pilot").'])
            ->end();
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('fullName', null, ['label' => 'Name'])
            ->add('username')
            ->add('email', FieldDescriptionInterface::TYPE_EMAIL)
            ->add('roleLabels', FieldDescriptionInterface::TYPE_ARRAY, ['label' => 'Roles', 'template' => 'admin/user/show_roles.html.twig'])
            ->add('enabled')
            ->add('pilot')
            ->add('lastLoginAt', null, ['label' => 'Last login']);
    }

    protected function prePersist(object $object): void
    {
        $this->hashPassword($object);
    }

    protected function preUpdate(object $object): void
    {
        $this->hashPassword($object);
    }

    private function hashPassword(User $user): void
    {
        $plainPassword = $user->getPlainPassword();
        if (null === $plainPassword || '' === $plainPassword) {
            return;
        }

        $user->setPassword($this->passwordHasher->hashPassword($user, $plainPassword));
        $user->setPlainPassword(null);
    }
}
