<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\Customer;
use App\Enum\CustomerType;
use App\Repository\CustomerRepository;
use Knp\Menu\ItemInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\Extension\Core\Type\ChoiceType;
use Symfony\Component\Form\Extension\Core\Type\CountryType;
use Symfony\Component\Form\Extension\Core\Type\EmailType;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
use Symfony\Component\Form\Extension\Core\Type\PercentType;
use Symfony\Component\Form\Extension\Core\Type\TelType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Translation\TranslatableMessage;
use Symfony\Contracts\Translation\TranslatableInterface;
use Vivace\AdminBundle\Admin\AbstractAdmin;
use Vivace\AdminBundle\Admin\AdminInterface;
use Vivace\AdminBundle\Datagrid\DatagridInterface;
use Vivace\AdminBundle\Datagrid\DatagridMapper;
use Vivace\AdminBundle\Datagrid\ListMapper;
use Vivace\AdminBundle\Datagrid\ProxyQueryInterface;
use Vivace\AdminBundle\FieldDescription\FieldDescriptionInterface;
use Vivace\AdminBundle\Filter\Model\FilterData;
use Vivace\AdminBundle\Form\FormMapper;
use Vivace\AdminBundle\Form\Type\ChoiceFieldMaskType;
use Vivace\AdminBundle\Form\Type\ModelType;
use Vivace\AdminBundle\Show\ShowMapper;
use Vivace\AdminlteThemeBundle\Datagrid\FilterPosition;
use Vivace\AdminORMBundle\Datagrid\ProxyQuery;
use Vivace\AdminORMBundle\Filter\BooleanFilter;
use Vivace\AdminORMBundle\Filter\CallbackFilter;
use Vivace\AdminORMBundle\Filter\ChoiceFilter;
use Vivace\AdminORMBundle\Filter\DateRangeFilter;
use Vivace\AdminORMBundle\Filter\ModelFilter;
use Vivace\Form\Type\DateRangePickerType;

/**
 * The customers: a form whose fields follow the customer type (ChoiceFieldMaskType), a child admin with the orders of
 * a customer (CustomerOrderAdmin), and the filter "New customers" that the dashboard counts. A customer with orders
 * cannot be deleted.
 *
 * @extends AbstractAdmin<Customer>
 */
final class CustomerAdmin extends AbstractAdmin implements GuardsDeletion
{
    public const NEW_WITHIN = ['Last 7 days' => 7, 'Last 30 days' => 30, 'Last 90 days' => 90];

    public function __construct(
        private readonly CustomerRepository $customers,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    public function toString(object $object): string
    {
        return $object->getName();
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY]    = 'number';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    /**
     * Customers are set inactive rather than deleted; one at a time, GuardedDeleteController keeps those with orders.
     */
    protected function configureBatchActions(array $actions): array
    {
        unset($actions['delete']);

        return $actions;
    }

    public function whyNotDeletable(object $object): ?TranslatableInterface
    {
        return $object->getOrders()->isEmpty() ? null : new TranslatableMessage(
            '%name% has orders and cannot be deleted. Set the customer inactive instead.',
            ['%name%' => $object->getName()],
        );
    }

    public function getExportFormats(): array
    {
        return ['csv', 'xlsx', 'ods', 'json'];
    }

    protected function configureExportFields(): array
    {
        return [
            'Number'         => 'number',
            'Name'           => 'name',
            'Type'           => 'type.value',
            'Contact person' => 'contactPerson',
            'Email'          => 'email',
            'Phone'          => 'phone',
            'Street'         => 'street',
            'Postal code'    => 'postalCode',
            'City'           => 'city',
            'Country'        => 'country',
            'VAT number'     => 'vatNumber',
            'Created at'     => 'createdAt',
        ];
    }

    protected function configureTabMenu(ItemInterface $menu, string $action, ?AdminInterface $childAdmin = null): void
    {
        $customer = $this->hasSubject() ? $this->getSubject() : null;
        if (null === $customer || null === $customer->getId() || (null === $childAdmin && !\in_array($action, ['show', 'edit'], true))) {
            return;
        }

        // the pages of the customer and the orders of the customer (the child admin), also on the pages of the child
        $id = $this->getUrlSafeIdentifier($customer);
        $menu->addChild('Customer', $this->generateMenuUrl('show', ['id' => $id]))->setAttribute('icon', 'fas fa-user');
        if ($this->hasAccess('edit', $customer)) {
            $menu->addChild('Edit', $this->generateMenuUrl('edit', ['id' => $id]))->setAttribute('icon', 'fas fa-pen');
        }
        $orders = $this->getChild('admin.customer_order');
        if ($orders->hasAccess('list')) {
            $menu->addChild('Orders', $this->generateMenuUrl('admin.customer_order.list', ['id' => $id]))
                ->setAttribute('icon', 'fas fa-receipt');
        }
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('number')
            ->addIdentifier('name', FieldDescriptionInterface::TYPE_STRING, ['sortable' => false])
            ->add('type', FieldDescriptionInterface::TYPE_ENUM, ['template' => 'admin/field/list_badge.html.twig'])
            ->add('city')
            ->add('accountManager')
            ->add('orders', null, ['label' => 'Orders', 'template' => 'admin/customer/list_orders.html.twig', 'sortable' => false])
            ->add('createdAt', FieldDescriptionInterface::TYPE_DATE, ['label' => 'Customer since'])
            ->add('active', null, ['editable' => true])
            ->add(ListMapper::NAME_ACTIONS, null, ['actions' => ['show' => [], 'edit' => [], 'delete' => []]]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('number', null, [FilterPosition::OPTION => FilterPosition::Column])
            // the name of a company or a person; also the property of the customer autocompletes of the orders
            ->add('name', CallbackFilter::class, [
                FilterPosition::OPTION => FilterPosition::Column,
                'callback'             => $this->filterName(...),
            ])
            ->add('type', ChoiceFilter::class, [
                FilterPosition::OPTION => FilterPosition::Column,
                'field_type'           => EnumType::class,
                'field_options'        => ['class' => CustomerType::class],
            ])
            ->add('city', null, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('active', BooleanFilter::class, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('accountManager', ModelFilter::class)
            ->add('new', CallbackFilter::class, [
                'label'         => 'New customers',
                'callback'      => $this->filterNew(...),
                'field_type'    => ChoiceType::class,
                'field_options' => ['choices' => self::NEW_WITHIN],
            ])
            ->add('createdAt', DateRangeFilter::class, ['label' => 'Customer since', 'field_type' => DateRangePickerType::class])
            ->add('email')
            ->add('postalCode')
            // The global search takes only searchable filters, not a callback filter like "name": it finds a customer by
            // these, which the filter form leaves out, because "name" covers them there.
            ->add('companyName', null, ['show_filter' => false])
            ->add('firstName', null, ['show_filter' => false])
            ->add('lastName', null, ['show_filter' => false]);
    }

    /**
     * @param ProxyQueryInterface<Customer> $query
     */
    private function filterName(ProxyQueryInterface $query, string $alias, string $field, FilterData $data): bool
    {
        if (!$data->hasValue() || !\is_string($data->getValue()) || '' === trim($data->getValue())) {
            return false;
        }

        \assert($query instanceof ProxyQuery);
        $parameter = 'name_' . $query->getUniqueParameterId();
        $query->getQueryBuilder()
            ->andWhere(\sprintf(
                "LOWER(%1\$s.companyName) LIKE :%2\$s OR LOWER(CONCAT(%1\$s.firstName, ' ', %1\$s.lastName)) LIKE :%2\$s OR LOWER(%1\$s.number) LIKE :%2\$s",
                $alias,
                $parameter,
            ))
            ->setParameter($parameter, '%' . mb_strtolower(trim($data->getValue())) . '%');

        return true;
    }

    /**
     * The customers created in the last days, counted back from today.
     *
     * @param ProxyQueryInterface<Customer> $query
     */
    private function filterNew(ProxyQueryInterface $query, string $alias, string $field, FilterData $data): bool
    {
        if (!$data->hasValue() || !is_numeric($data->getValue())) {
            return false;
        }

        \assert($query instanceof ProxyQuery);
        $parameter = 'new_' . $query->getUniqueParameterId();
        $query->getQueryBuilder()
            ->andWhere(\sprintf('%s.createdAt >= :%s', $alias, $parameter))
            ->setParameter($parameter, $this->clock->now()->setTime(0, 0)->modify(\sprintf('-%d days', (int) $data->getValue())));

        return true;
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->tab('General')
                ->with('Customer', ['class' => 'col-lg-7'])
                    // shows the fields of a company or of a person, depending on the type
                    ->add('type', ChoiceFieldMaskType::class, [
                        'choices'      => CustomerType::cases(),
                        'choice_value' => static fn (?CustomerType $type): ?string => $type?->value,
                        'choice_label' => static fn (CustomerType $type): string => $type->label(),
                        'map'          => [
                            CustomerType::Business->value => ['companyName', 'contactPerson', 'vatNumber'],
                            CustomerType::Private->value  => ['firstName', 'lastName'],
                        ],
                    ])
                    ->add('companyName', null, ['required' => false])
                    ->add('contactPerson', null, ['required' => false])
                    ->add('vatNumber', null, ['label' => 'VAT number', 'required' => false, 'attr' => ['placeholder' => 'CHE-123.456.789 MWST']])
                    ->add('firstName', null, ['required' => false])
                    ->add('lastName', null, ['required' => false])
                    ->add('email', EmailType::class)
                    ->add('phone', TelType::class, ['required' => false])
                ->end()
                ->with('Address', ['class' => 'col-lg-5'])
                    ->add('street')
                    ->add('postalCode')
                    ->add('city')
                    ->add('country', CountryType::class, ['preferred_choices' => ['CH', 'LI', 'DE', 'AT', 'FR', 'IT']])
                    ->add('language', ChoiceType::class, ['label' => 'Correspondence language', 'choices' => Customer::LANGUAGES])
                ->end()
            ->end()
            ->tab('Terms')
                ->with('Terms', ['class' => 'col-lg-7'])
                    ->add('accountManager', ModelType::class, ['required' => false, 'btn_add' => false, 'placeholder' => 'Nobody'])
                    ->add('paymentTerms', ChoiceType::class, ['choices' => Customer::PAYMENT_TERMS, 'expanded' => true])
                    ->add('discount', PercentType::class, ['type' => 'integer', 'help' => 'On the list prices, up to 30 %.'])
                    ->add('creditLimit', MoneyType::class, ['currency' => 'CHF', 'required' => false])
                    ->add('active', null, ['help' => 'Inactive customers cannot order any more.'])
                ->end()
                ->with('Notes', ['class' => 'col-lg-5'])
                    ->add('notes', TextareaType::class, ['required' => false, 'label' => false, 'attr' => ['rows' => 8]])
                ->end()
            ->end();
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->with('Customer', ['class' => 'col-lg-6'])
                ->add('number')
                ->add('name', FieldDescriptionInterface::TYPE_STRING)
                ->add('type', FieldDescriptionInterface::TYPE_ENUM, ['template' => 'admin/field/show_badge.html.twig'])
                ->add('contactPerson')
                ->add('vatNumber', null, ['label' => 'VAT number'])
                ->add('email', FieldDescriptionInterface::TYPE_EMAIL)
                ->add('phone')
                ->add('createdAt', FieldDescriptionInterface::TYPE_DATE, ['label' => 'Customer since'])
            ->end()
            ->with('Address and terms', ['class' => 'col-lg-6'])
                ->add('street')
                ->add('postalCode')
                ->add('city')
                ->add('country', FieldDescriptionInterface::TYPE_CHOICE, ['template' => 'admin/field/show_country.html.twig'])
                ->add('accountManager')
                ->add('paymentTerms', FieldDescriptionInterface::TYPE_CHOICE, ['choices' => array_flip(Customer::PAYMENT_TERMS), 'choice_translation_domain' => 'messages'])
                ->add('discount', FieldDescriptionInterface::TYPE_PERCENT, ['template' => 'admin/field/show_percent.html.twig'])
                ->add('creditLimit', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF'])
                ->add('active')
                ->add('notes')
            ->end()
            ->with('Latest orders')
                ->add('orders', null, ['label' => false, 'template' => 'admin/customer/show_orders.html.twig'])
            ->end();
    }

    protected function alterNewInstance(object $object): void
    {
        $object->setCreatedAt($this->clock->now());
    }

    protected function prePersist(object $object): void
    {
        $object->setNumber($this->customers->nextNumber());
    }
}
