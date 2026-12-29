<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\Address;
use App\Entity\Customer;
use App\Entity\Order;
use App\Enum\CustomerType;
use App\Enum\OrderStatus;
use App\Enum\ShippingMethod;
use App\Repository\OrderRepository;
use Knp\Menu\ItemInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Datagrid\DatagridInterface;
use Vivace\AdminBundle\Datagrid\DatagridMapper;
use Vivace\AdminBundle\Datagrid\ListMapper;
use Vivace\AdminBundle\Datagrid\ProxyQueryInterface;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Vivace\AdminBundle\Filter\Model\FilterData;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Form\Type\AdminType;
use Vivace\AdminBundle\Form\Type\ModelAutocompleteType;
use Vivace\AdminBundle\Route\RouteCollectionInterface;
use Vivace\AdminBundle\Show\ShowMapper;
use Vivace\AdminlteThemeBundle\Datagrid\FilterPosition;
use Vivace\AdminORMBundle\Datagrid\ProxyQuery;
use Vivace\AdminORMBundle\Filter\CallbackFilter;
use Vivace\AdminORMBundle\Filter\ChoiceFilter;
use Vivace\AdminORMBundle\Filter\DateRangeFilter;
use Vivace\AdminORMBundle\Filter\ModelFilter;
use Vivace\AdminORMBundle\Filter\NumberFilter;
use Vivace\Form\Type\CollectionType;
use Vivace\Form\Type\DateRangePickerType;
use Vivace\Form\Type\DateTimePickerType;

/**
 * The orders: the list of the website's screenshots, with filters under the column headers and in the panel, inline
 * editing of the status, the batch action "Mark as shipped", the export, and the form with the tabs General (the
 * order, its items as an inline table and the delivery) and Delivery address (an embedded admin form).
 * CustomerOrderAdmin shows the same orders as a child admin of a customer.
 *
 * @extends AbstractAdmin<Order>
 */
class OrderAdmin extends AbstractAdmin
{
    /** The periods of the filter "Ordered within", in days. */
    public const PERIODS = ['Last 7 days' => 7, 'Last 30 days' => 30, 'Last 90 days' => 90, 'Last 12 months' => 365];

    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    public function toString(object $object): string
    {
        return (string) $object;
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY]    = 'orderDate';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        $collection->add('delivery_note', $this->getRouterIdParameter() . '/delivery-note', methods: ['GET']);
    }

    protected function getAccessMapping(): array
    {
        return ['deliveryNote' => 'VIEW'];
    }

    protected function configureBatchActions(array $actions): array
    {
        if ($this->hasRoute('edit') && $this->hasAccess('edit')) {
            $actions['ship'] = [
                'label'              => 'Mark as shipped',
                'translation_domain' => 'messages',
                'ask_confirmation'   => true,
            ];
        }

        return $actions;
    }

    public function getExportFormats(): array
    {
        return ['csv', 'xlsx', 'ods', 'json'];
    }

    protected function configureExportFields(): array
    {
        return [
            'Number'          => 'number',
            'Customer'        => 'customer.name',
            'Customer number' => 'customer.number',
            'Status'          => 'status.value',
            'Order date'      => 'orderDate',
            'Total CHF'       => 'total',
            'Shipping method' => 'shippingMethod.value',
            'Shipped at'      => 'shippedAt',
            'Reference'       => 'reference',
        ];
    }

    protected function configureTabMenu(ItemInterface $menu, string $action, ?AdminInterface $childAdmin = null): void
    {
        if (null !== $childAdmin || !\in_array($action, ['show', 'edit'], true) || !$this->hasSubject()) {
            return;
        }

        $order = $this->getSubject();
        $id    = $this->getUrlSafeIdentifier($order);
        if ('edit' === $action && $this->hasAccess('show', $order)) {
            $menu->addChild('Show', $this->generateMenuUrl('show', ['id' => $id]))->setAttribute('icon', 'fas fa-eye');
        }
        if ('show' === $action && $this->hasAccess('edit', $order)) {
            $menu->addChild('Edit', $this->generateMenuUrl('edit', ['id' => $id]))->setAttribute('icon', 'fas fa-pen');
        }
        if ($this->hasAccess('show', $order)) {
            $menu->addChild('Delivery note', $this->generateMenuUrl('delivery_note', ['id' => $id]))->setAttribute('icon', 'fas fa-print');
        }

        $invoice  = $order->getInvoice();
        $invoices = $this->getConfigurationPool()->getAdminByAdminCode('admin.invoice');
        if (null !== $invoice && $invoices->hasAccess('show', $invoice)) {
            $menu->addChild('Invoice', $invoices->generateMenuUrl('show', ['id' => $invoices->getUrlSafeIdentifier($invoice)]))
                ->setAttribute('icon', 'fas fa-file-invoice');
        }
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list->addIdentifier('number', null, ['template' => 'admin/order/list_number.html.twig']);
        // the orders of a customer (CustomerOrderAdmin) leave out the customer
        if (!$this->isChild()) {
            $list->add('customer', null, ['route' => ['name' => 'show']]);
        }
        $list
            ->add('status', FieldDescriptionInterface::TYPE_ENUM, [
                'template'                  => 'admin/field/list_badge.html.twig',
                'editable'                  => true,
                'class'                     => OrderStatus::class,
                'choices'                   => self::enumChoices(OrderStatus::cases()),
                'choice_translation_domain' => 'messages',
            ])
            ->add('total', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF'])
            ->add('orderDate')
            ->add(ListMapper::NAME_ACTIONS, null, [
                'actions' => [
                    'show'          => [],
                    'edit'          => [],
                    'delivery_note' => ['template' => 'admin/order/list__action_delivery_note.html.twig'],
                    'delete'        => [],
                ],
            ]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter->add('number', NumberFilter::class, [FilterPosition::OPTION => FilterPosition::Column]);
        if (!$this->isChild()) {
            $filter
                ->add('customer', ModelFilter::class, [
                    FilterPosition::OPTION => FilterPosition::Column,
                    'field_type'           => ModelAutocompleteType::class,
                    'field_options'        => ['property' => 'name', 'minimum_input_length' => 2],
                ])
                ->add('customer.type', ChoiceFilter::class, [
                    'field_type'    => EnumType::class,
                    'field_options' => ['class' => CustomerType::class],
                    'show_filter'   => true,
                ]);
        }
        $filter
            ->add('status', ChoiceFilter::class, [
                FilterPosition::OPTION => FilterPosition::Column,
                'field_type'           => EnumType::class,
                'field_options'        => ['class' => OrderStatus::class, 'multiple' => true],
            ])
            ->add('total', NumberFilter::class, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('orderDate', DateRangeFilter::class, [
                'field_type'  => DateRangePickerType::class,
                'show_filter' => true,
            ])
            ->add('period', CallbackFilter::class, [
                'label'         => 'Ordered within',
                'callback'      => $this->filterPeriod(...),
                'field_type'    => ChoiceType::class,
                'field_options' => ['choices' => self::PERIODS],
            ])
            ->add('shippingMethod', ChoiceFilter::class, [
                'field_type'    => EnumType::class,
                'field_options' => ['class' => ShippingMethod::class],
            ])
            ->add('reference');
    }

    /**
     * The orders of the last days, counted back from today; the revenue on the dashboard links to it.
     *
     * @param ProxyQueryInterface<Order> $query
     */
    private function filterPeriod(ProxyQueryInterface $query, string $alias, string $field, FilterData $data): bool
    {
        if (!$data->hasValue() || !is_numeric($data->getValue())) {
            return false;
        }

        \assert($query instanceof ProxyQuery);
        $since     = $this->clock->now()->setTime(0, 0)->modify(\sprintf('-%d days', (int) $data->getValue()));
        $parameter = 'period_' . $query->getUniqueParameterId();
        $query->getQueryBuilder()
            ->andWhere(\sprintf('%s.orderDate >= :%s', $alias, $parameter))
            ->setParameter($parameter, $since);

        return true;
    }

    /**
     * The tab "General" in two columns: the order and its items in the wide one, the delivery beside them in the
     * narrow one (the class "demo-aside", see css/demo.css); the delivery address in a tab of its own.
     */
    protected function configureFormFields(FormMapper $form): void
    {
        // two fields side by side in the card of the order
        $half = ['class' => 'col-md-6'];
        // date and time without seconds; form-extensions derives the format of the user's language from it
        $noSeconds = ['display' => ['components' => ['seconds' => false]]];

        $form
            ->tab('General')
                ->with('Order', ['class' => 'col-lg-8'])
                    ->ifFalse($this->isChild())
                        ->add('customer', ModelAutocompleteType::class, [
                            'property'             => 'name',
                            'minimum_input_length' => 2,
                            'placeholder'          => 'Search by name or customer number',
                            'btn_add'              => false,
                            'row_attr'             => $half,
                        ])
                    ->ifEnd()
                    ->add('status', EnumType::class, ['class' => OrderStatus::class, 'row_attr' => $half])
                    ->add('orderDate', DateTimePickerType::class, ['input' => 'datetime_immutable', 'datepicker_options' => $noSeconds, 'row_attr' => $half])
                    ->add('reference', null, [
                        'help'     => 'The customer\'s own reference, e.g. the number of their purchase order.',
                        'row_attr' => $half,
                    ])
                ->end()
                ->with('Items', ['class' => 'col-lg-8', 'description' => 'An item without a unit price gets the list price of its product.'])
                    ->add('items', CollectionType::class, ['by_reference' => false, 'label' => false], [
                        'edit'       => 'inline',
                        'inline'     => 'table',
                        'admin_code' => 'admin.order_item',
                    ])
                ->end()
                ->with('Delivery', ['class' => 'col-lg-4 demo-aside'])
                    ->add('shippingMethod', EnumType::class, ['class' => ShippingMethod::class])
                    ->add('shippedAt', DateTimePickerType::class, ['required' => false, 'input' => 'datetime_immutable', 'datepicker_options' => $noSeconds])
                    ->add('trackingNumber', null, ['required' => false])
                    ->add('internalNote', TextareaType::class, ['required' => false, 'attr' => ['rows' => 4], 'help' => 'Only for the staff.'])
                ->end()
            ->end()
            ->tab('Delivery address')
                ->with('Delivery address', ['class' => 'col-lg-8'])
                    ->add('deliveryAddress', AdminType::class, [
                        'label'  => false,
                        'delete' => false,
                        'help'   => 'Leave it empty to deliver to the customer\'s address.',
                    ], ['admin_code' => 'admin.address'])
                ->end()
            ->end();
    }

    /**
     * The groups of the form's tab "General", with the delivery address in the delivery. The labels of a show page
     * stand beside the values, so the delivery takes half of the width here, and the items the whole width below.
     */
    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->tab('General')
                ->with('Order', ['class' => 'col-lg-6'])
                    ->add('number', null, ['template' => 'admin/order/show_number.html.twig'])
                    ->add('customer', null, ['route' => ['name' => 'show']])
                    ->add('customer.type', FieldDescriptionInterface::TYPE_ENUM, ['template' => 'admin/field/show_badge.html.twig'])
                    ->add('status', FieldDescriptionInterface::TYPE_ENUM, ['template' => 'admin/field/show_badge.html.twig'])
                    ->add('orderDate')
                    ->add('reference')
                    ->add('total', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF'])
                    ->add('invoice', null, ['route' => ['name' => 'show']])
                ->end()
                ->with('Delivery', ['class' => 'col-lg-6'])
                    ->add('shippingMethod', FieldDescriptionInterface::TYPE_ENUM)
                    ->add('shippedAt')
                    ->add('trackingNumber')
                    ->add('deliveryAddress', null, ['template' => 'admin/order/show_address.html.twig'])
                    ->add('internalNote')
                ->end()
                ->with('Items', ['description' => 'An item without a unit price gets the list price of its product.'])
                    ->add('items', null, ['label' => false, 'template' => 'admin/order/show_items.html.twig'])
                ->end()
            ->end();
    }

    protected function alterNewInstance(object $object): void
    {
        $object->setOrderDate($this->clock->now());
    }

    protected function prePersist(object $object): void
    {
        $object->setNumber($this->orders->nextNumber());
        $this->prepare($object);
    }

    protected function preUpdate(object $object): void
    {
        $this->prepare($object);
    }

    /**
     * Gives items without a price the list price, sums up the order and delivers to the customer's address when the
     * form left the delivery address empty.
     */
    private function prepare(Order $order): void
    {
        foreach ($order->getItems() as $item) {
            $item->setOrder($order);
            $item->applyListPrice();
        }
        $order->recalculate();

        $address  = $order->getDeliveryAddress();
        $customer = $order->getCustomer();
        if (null !== $customer && (null === $address || $address->isEmpty())) {
            $order->setDeliveryAddress(self::addressOf($customer, $address ?? new Address()));
        }
    }

    private static function addressOf(Customer $customer, Address $address): Address
    {
        $address->setRecipient($customer->getName());
        $address->setStreet($customer->getStreet());
        $address->setPostalCode($customer->getPostalCode());
        $address->setCity($customer->getCity());
        $address->setCountry($customer->getCountry());

        return $address;
    }

    /**
     * The choices of an enum for inline editing in the list: its values with their labels.
     *
     * @param list<OrderStatus> $cases
     *
     * @return array<string, string>
     */
    private static function enumChoices(array $cases): array
    {
        $choices = [];
        foreach ($cases as $case) {
            $choices[$case->value] = $case->label();
        }

        return $choices;
    }
}
