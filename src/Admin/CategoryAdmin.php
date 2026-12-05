<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\Category;
use Doctrine\ORM\EntityRepository;
use Doctrine\ORM\QueryBuilder;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Component\Form\Extension\Core\Type\ColorType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Datagrid\DatagridInterface;
use Vivace\AdminBundle\Datagrid\DatagridMapper;
use Vivace\AdminBundle\Datagrid\ListMapper;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Show\ShowMapper;
use Vivace\AdminlteThemeBundle\Datagrid\FilterPosition;

/**
 * The categories of the catalog in two levels, sorted by section and position.
 *
 * @extends AbstractAdmin<Category>
 */
final class CategoryAdmin extends AbstractAdmin implements GuardsDeletion
{
    /**
     * Only an empty category can go: its products and categories would lose their place in the catalog.
     */
    public function whyNotDeletable(object $object): ?TranslatableInterface
    {
        return $object->getProducts()->isEmpty() && $object->getChildren()->isEmpty() ? null : new TranslatableMessage(
            '%name% still has products or categories and cannot be deleted.',
            ['%name%' => $object->getName()],
        );
    }

    protected function configureBatchActions(array $actions): array
    {
        unset($actions['delete']);

        return $actions;
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY]    = 'position';
        $sortValues[DatagridInterface::SORT_ORDER] = 'ASC';
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->add('color', FieldDescriptionInterface::TYPE_STRING, ['label' => false, 'template' => 'admin/category/list_color.html.twig'])
            ->addIdentifier('name')
            ->add('parent', null, ['label' => 'Section'])
            ->add('products', null, ['label' => 'Products', 'template' => 'admin/category/list_products.html.twig', 'sortable' => false])
            ->add('position', null, ['editable' => true])
            ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['show' => [], 'edit' => [], 'delete' => []]]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('name', null, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('parent', null, ['label' => 'Section', FilterPosition::OPTION => FilterPosition::Column]);
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $category = $this->hasSubject() ? $this->getSubject() : null;

        $form
            ->with('Category', ['class' => 'col-lg-8'])
                ->add('name')
                // a category belongs to a section; sections (no parent) cannot be nested any deeper
                ->add('parent', EntityType::class, [
                    'label'         => 'Section',
                    'class'         => Category::class,
                    'required'      => false,
                    'placeholder'   => 'None: this is a section',
                    'query_builder' => static function (EntityRepository $repository) use ($category): QueryBuilder {
                        $query = $repository->createQueryBuilder('c')->where('c.parent IS NULL')->orderBy('c.position', \SortDirection::Ascending);
                        if (null !== $category?->getId()) {
                            $query->andWhere('c.id != :self')->setParameter('self', $category->getId());
                        }

                        return $query;
                    },
                ])
                ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 4]])
            ->end()
            ->with('Display', ['class' => 'col-lg-4'])
                ->add('color', ColorType::class, ['help' => 'The color of the product pictures.'])
                ->add('position')
            ->end();
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->add('name')
            ->add('parent', null, ['label' => 'Section'])
            ->add('description')
            ->add('color', FieldDescriptionInterface::TYPE_STRING, ['template' => 'admin/category/show_color.html.twig'])
            ->add('children', null, ['label' => 'Categories', 'route' => ['name' => 'show']])
            ->add('products', null, ['route' => ['name' => 'show']]);
    }
}
