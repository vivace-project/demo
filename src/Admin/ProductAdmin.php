<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\OrderItem;
use App\Entity\Product;
use App\Feature\Features;
use App\Service\ProductImage;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\IntegerType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vich\UploaderBundle\Form\Type\VichImageType;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Datagrid\DatagridInterface;
use Vivace\AdminBundle\Datagrid\DatagridMapper;
use Vivace\AdminBundle\Datagrid\ListMapper;
use Vivace\AdminBundle\Datagrid\ProxyQueryInterface;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Vivace\AdminBundle\Filter\Model\FilterData;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Form\Type\ModelAutocompleteType;
use Vivace\AdminBundle\Form\Type\ModelListType;
use Vivace\AdminBundle\Object\Metadata;
use Vivace\AdminBundle\Object\MetadataInterface;
use Vivace\AdminBundle\Show\ShowMapper;
use Vivace\AdminlteThemeBundle\Datagrid\FilterPosition;
use Vivace\AdminORMBundle\Datagrid\ProxyQuery;
use Vivace\AdminORMBundle\Filter\BooleanFilter;
use Vivace\AdminORMBundle\Filter\CallbackFilter;
use Vivace\AdminORMBundle\Filter\ModelFilter;
use Vivace\AdminORMBundle\Filter\NumberFilter;
use Vivace\FeatureFlagBundle\FeatureFlagManagerInterface;
use Vivace\Form\Type\BooleanType;

/**
 * The products: a mosaic view with a picture of each product, inline editing of price, stock and "active" in the list,
 * the category in the modal of the list widget (ModelListType), the accessories as a many-to-many autocomplete, the
 * upload of a picture while the feature flag product_picture_upload is on, and a preview of the product card before
 * saving.
 *
 * @extends AbstractAdmin<Product>
 */
final class ProductAdmin extends AbstractAdmin implements GuardsDeletion
{
    /** the form has the button "Preview", which shows the product card with the unsaved changes */
    protected $supportsPreviewMode = true;

    public function __construct(
        private readonly ProductImage $images,
        private readonly FeatureFlagManagerInterface $features,
        private readonly EntityManagerInterface $entityManager,
    ) {
        parent::__construct();
    }

    /**
     * Products in orders are set inactive rather than deleted.
     */
    public function whyNotDeletable(object $object): ?TranslatableInterface
    {
        $items = $this->entityManager->getRepository(OrderItem::class)->count(['product' => $object]);

        return 0 === $items ? null : new TranslatableMessage(
            '%name% is in orders and cannot be deleted. Set the product inactive instead.',
            ['%name%' => (string) $object],
        );
    }

    protected function configureBatchActions(array $actions): array
    {
        unset($actions['delete']);

        return $actions;
    }

    protected function configure(): void
    {
        $this->setTemplate('preview', 'admin/product/preview.html.twig');
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY]    = 'sku';
        $sortValues[DatagridInterface::SORT_ORDER] = 'ASC';
    }

    /**
     * Title, description and picture of a product in the mosaic view; the title is also the label of the product in
     * the autocompletes.
     */
    public function getObjectMetadata(object $object): MetadataInterface
    {
        return new Metadata(
            (string) $object,
            \sprintf('%s - CHF %s - %d in stock', $object->getCategory()?->getName(), $object->getPrice(), $object->getStock()),
            $this->images->url($object),
        );
    }

    public function getExportFormats(): array
    {
        return ['csv', 'xlsx', 'ods', 'json'];
    }

    protected function configureExportFields(): array
    {
        return [
            'SKU'       => 'sku',
            'Name'      => 'name',
            'Category'  => 'category.path',
            'Price CHF' => 'price',
            'Unit'      => 'unit',
            'Stock'     => 'stock',
            'Active'    => 'active',
        ];
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->add('picture', FieldDescriptionInterface::TYPE_STRING, [
                'virtual_field' => true,
                'label'         => false,
                'template'      => 'admin/product/list_picture.html.twig',
            ])
            ->addIdentifier('sku', null, ['label' => 'SKU'])
            ->addIdentifier('name')
            ->add('category', null, ['route' => ['name' => 'show']])
            ->add('price', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF', 'editable' => true])
            ->add('stock', null, ['editable' => true, 'template' => 'admin/product/list_stock.html.twig'])
            ->add('active', null, ['editable' => true])
            ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['show' => [], 'edit' => [], 'delete' => []]]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        // sku and name are also the properties of the product autocompletes (order items, accessories)
        $filter
            ->add('sku', null, ['label' => 'SKU', FilterPosition::OPTION => FilterPosition::Column])
            ->add('name', null, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('category', ModelFilter::class, [FilterPosition::OPTION => FilterPosition::Column, 'field_options' => ['multiple' => true]])
            ->add('active', BooleanFilter::class, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('price', NumberFilter::class)
            ->add('lowStock', CallbackFilter::class, [
                'label'       => 'Low stock',
                'callback'    => $this->filterLowStock(...),
                'field_type'  => BooleanType::class,
                'show_filter' => true,
            ]);
    }

    /**
     * @param ProxyQueryInterface<Product> $query
     */
    private function filterLowStock(ProxyQueryInterface $query, string $alias, string $field, FilterData $data): bool
    {
        $value = $data->hasValue() ? (int) $data->getValue() : 0;
        if (!\in_array($value, [BooleanType::TYPE_YES, BooleanType::TYPE_NO], true)) {
            return false;
        }

        \assert($query instanceof ProxyQuery);
        $parameter = 'low_stock_' . $query->getUniqueParameterId();
        $query->getQueryBuilder()
            ->andWhere(\sprintf(BooleanType::TYPE_YES === $value ? '%s.stock < :%s' : '%s.stock >= :%s', $alias, $parameter))
            ->setParameter($parameter, Product::LOW_STOCK);

        return true;
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->tab('Product')
                ->with('Product', ['class' => 'col-lg-8'])
                    ->add('sku', null, ['label' => 'SKU', 'attr' => ['placeholder' => 'SKU-0000']])
                    ->add('name')
                    // the list of the categories in a modal, with "Add new" there as well
                    ->add('category', ModelListType::class, ['btn_delete' => false])
                    ->add('description', TextareaType::class, ['required' => false, 'attr' => ['rows' => 5]])
                ->end()
                ->with('Sales', ['class' => 'col-lg-4'])
                    ->add('price', MoneyType::class, ['currency' => 'CHF', 'help' => 'List price without VAT.'])
                    ->add('unit', ChoiceType::class, ['choices' => Product::UNITS])
                    ->add('stock', IntegerType::class, ['help' => \sprintf('Below %d the list marks the product.', Product::LOW_STOCK)])
                    ->add('active', null, ['help' => 'Inactive products cannot be ordered.'])
                ->end()
            ->end();
        // without the flag, the form has no file field: nothing that a request sends is stored
        if ($this->features->isEnabled(Features::PRODUCT_PICTURE_UPLOAD)) {
            $form
                ->tab('Picture')
                    ->with('Picture')
                        ->add('pictureFile', VichImageType::class, [
                            'label'        => false,
                            'required'     => false,
                            'download_uri' => false,
                            'asset_helper' => true,
                            'delete_label' => 'Remove the picture',
                            'help'         => 'JPEG, PNG or WebP, at most 2 MB and 4000 pixels wide and high. Without a picture, the demo draws one.',
                        ])
                    ->end()
                ->end();
        }
        $form
            ->tab('Accessories')
                ->with('Accessories')
                    ->add('accessories', ModelAutocompleteType::class, [
                        'property'             => ['sku', 'name'],
                        'multiple'             => true,
                        'required'             => false,
                        'minimum_input_length' => 1,
                        'by_reference'         => false,
                        'help'                 => 'Products a salesperson offers together with this one.',
                    ])
                ->end()
            ->end();
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->with('Product', ['class' => 'col-lg-8'])
                ->add('sku', null, ['label' => 'SKU'])
                ->add('name')
                ->add('category', null, ['route' => ['name' => 'show']])
                ->add('description')
                ->add('price', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF'])
                ->add('unit', FieldDescriptionInterface::TYPE_CHOICE, ['choices' => array_flip(Product::UNITS), 'choice_translation_domain' => 'messages'])
                ->add('stock')
                ->add('active')
                ->add('accessories', null, ['route' => ['name' => 'show']])
            ->end()
            ->with('Picture', ['class' => 'col-lg-4'])
                ->add('picture', FieldDescriptionInterface::TYPE_STRING, [
                    'virtual_field' => true,
                    'label'         => false,
                    'template'      => 'admin/product/show_picture.html.twig',
                ])
            ->end();
    }
}
