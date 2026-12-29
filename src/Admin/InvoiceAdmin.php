<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Admin;

use App\Entity\Invoice;
use App\Enum\InvoiceStatus;
use App\Feature\Features;
use App\Repository\InvoiceRepository;
use Psr\Clock\ClockInterface;
use Symfony\Component\Form\Extension\Core\Type\EnumType;
use Symfony\Component\Form\Extension\Core\Type\MoneyType;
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
use Vivace\AdminBundle\Route\RouteCollectionInterface;
use Vivace\AdminBundle\Show\ShowMapper;
use Vivace\AdminlteThemeBundle\Datagrid\FilterPosition;
use Vivace\AdminORMBundle\Datagrid\ProxyQuery;
use Vivace\AdminORMBundle\Filter\CallbackFilter;
use Vivace\AdminORMBundle\Filter\ChoiceFilter;
use Vivace\AdminORMBundle\Filter\DateRangeFilter;
use Vivace\AdminORMBundle\Filter\ModelFilter;
use Vivace\AdminORMBundle\Filter\NumberFilter;
use Vivace\FeatureFlagBundle\Attribute\FeatureEnabled;
use Vivace\Form\Type\BooleanType;
use Vivace\Form\Type\DatePickerType;
use Vivace\Form\Type\DateRangePickerType;

/**
 * The invoices of the paid and shipped orders, with the custom action "Mark as paid" (InvoiceAdminController, refused
 * while someone edits the invoice) and the batch action of the same name.
 *
 * The feature flag "invoicing" switches the whole admin off for an installation that does its invoicing elsewhere: the
 * admin then grants nothing, so the menu, the dashboard, the search and the links of other admins leave it out, and its
 * routes, the custom action included, answer 404.
 *
 * @extends AbstractAdmin<Invoice>
 */
#[FeatureEnabled(name: Features::INVOICING)]
final class InvoiceAdmin extends AbstractAdmin
{
    public function __construct(
        private readonly InvoiceRepository $invoices,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configureDefaultSortValues(array &$sortValues): void
    {
        $sortValues[DatagridInterface::SORT_BY]    = 'issuedAt';
        $sortValues[DatagridInterface::SORT_ORDER] = 'DESC';
    }

    protected function configureRoutes(RouteCollectionInterface $collection): void
    {
        // GET shows the question, POST marks the invoice as paid
        $collection->add('mark_paid', $this->getRouterIdParameter() . '/mark-paid', methods: ['GET', 'POST']);
    }

    protected function getAccessMapping(): array
    {
        return ['markPaid' => 'MARK_PAID'];
    }

    protected function configureBatchActions(array $actions): array
    {
        if ($this->hasRoute('mark_paid') && $this->hasAccess('markPaid')) {
            $actions['mark_paid'] = [
                'label'              => 'Mark as paid',
                'translation_domain' => 'messages',
                'ask_confirmation'   => true,
            ];
        }

        return $actions;
    }

    protected function configureActionButtons(array $buttonList, string $action, ?object $object = null): array
    {
        if (
            $object instanceof Invoice
            && !$object->isPaid()
            && \in_array($action, ['show', 'edit'], true)
            && $this->hasAccess('markPaid', $object)
        ) {
            $buttonList['mark_paid'] = ['template' => 'admin/invoice/button_mark_paid.html.twig'];
        }

        return $buttonList;
    }

    public function getExportFormats(): array
    {
        return ['csv', 'xlsx', 'ods', 'json'];
    }

    protected function configureExportFields(): array
    {
        return [
            'Number'     => 'number',
            'Order'      => 'order.number',
            'Customer'   => 'order.customer.name',
            'Issued at'  => 'issuedAt',
            'Due at'     => 'dueAt',
            'Amount CHF' => 'amount',
            'Status'     => 'status.value',
            'Paid at'    => 'paidAt',
        ];
    }

    protected function configureListFields(ListMapper $list): void
    {
        $list
            ->addIdentifier('number')
            ->add('order.customer', null, ['label' => 'Customer', 'route' => ['name' => 'show']])
            ->add('order', null, ['route' => ['name' => 'show']])
            ->add('issuedAt', null, ['label' => 'Date'])
            ->add('dueAt', null, ['label' => 'Due', 'template' => 'admin/invoice/list_due.html.twig'])
            ->add('amount', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF'])
            ->add('status', FieldDescriptionInterface::TYPE_ENUM, ['template' => 'admin/invoice/list_status.html.twig'])
            ->add(ListMapper::NAME_ACTIONS, null, [
                'actions' => [
                    'show'      => [],
                    'edit'      => [],
                    'mark_paid' => ['template' => 'admin/invoice/list__action_mark_paid.html.twig'],
                ],
            ]);
    }

    protected function configureDatagridFilters(DatagridMapper $filter): void
    {
        $filter
            ->add('number', null, [FilterPosition::OPTION => FilterPosition::Column])
            ->add('order.customer', ModelFilter::class, [
                'label'                => 'Customer',
                FilterPosition::OPTION => FilterPosition::Column,
                'field_type'           => ModelAutocompleteType::class,
                'field_options'        => ['property' => 'name', 'minimum_input_length' => 2],
            ])
            ->add('status', ChoiceFilter::class, [
                FilterPosition::OPTION => FilterPosition::Column,
                'field_type'           => EnumType::class,
                'field_options'        => ['class' => InvoiceStatus::class],
            ])
            ->add('overdue', CallbackFilter::class, [
                'callback'    => $this->filterOverdue(...),
                'field_type'  => BooleanType::class,
                'show_filter' => true,
            ])
            ->add('issuedAt', DateRangeFilter::class, ['label' => 'Date', 'field_type' => DateRangePickerType::class, 'show_filter' => true])
            ->add('dueAt', DateRangeFilter::class, ['label' => 'Due', 'field_type' => DateRangePickerType::class])
            ->add('amount', NumberFilter::class);
    }

    /**
     * "Yes": open invoices whose due date has passed; "No": all others.
     *
     * @param ProxyQueryInterface<Invoice> $query
     */
    private function filterOverdue(ProxyQueryInterface $query, string $alias, string $field, FilterData $data): bool
    {
        $value = $data->hasValue() ? (int) $data->getValue() : 0;
        if (!\in_array($value, [BooleanType::TYPE_YES, BooleanType::TYPE_NO], true)) {
            return false;
        }

        \assert($query instanceof ProxyQuery);
        $id      = $query->getUniqueParameterId();
        $overdue = \sprintf('%1$s.status = :open_%2$d AND %1$s.dueAt < :today_%2$d', $alias, $id);
        $query->getQueryBuilder()
            ->andWhere(BooleanType::TYPE_YES === $value ? $overdue : \sprintf('NOT (%s)', $overdue))
            ->setParameter('open_' . $id, InvoiceStatus::Open)
            ->setParameter('today_' . $id, $this->clock->now()->setTime(0, 0));

        return true;
    }

    protected function configureFormFields(FormMapper $form): void
    {
        $form
            ->with('Invoice', ['class' => 'col-lg-7'])
                // a modal with the list of the orders to choose from
                ->add('order', ModelListType::class, ['btn_add' => false, 'btn_delete' => false])
                ->add('issuedAt', DatePickerType::class, ['label' => 'Date', 'input' => 'datetime_immutable'])
                ->add('dueAt', DatePickerType::class, ['label' => 'Due', 'input' => 'datetime_immutable'])
                ->add('amount', MoneyType::class, ['currency' => 'CHF', 'help' => 'Leave it at 0 for the total of the order.'])
            ->end()
            ->with('Payment', ['class' => 'col-lg-5'])
                ->add('status', EnumType::class, ['class' => InvoiceStatus::class, 'expanded' => true])
                ->add('paidAt', DatePickerType::class, ['label' => 'Paid on', 'required' => false, 'input' => 'datetime_immutable'])
            ->end();
    }

    protected function configureShowFields(ShowMapper $show): void
    {
        $show
            ->with('Invoice', ['class' => 'col-lg-6'])
                ->add('number')
                ->add('order', null, ['route' => ['name' => 'show']])
                ->add('order.customer', null, ['label' => 'Customer', 'route' => ['name' => 'show']])
                ->add('issuedAt', null, ['label' => 'Date'])
                ->add('dueAt', null, ['label' => 'Due'])
                ->add('amount', FieldDescriptionInterface::TYPE_CURRENCY, ['currency' => 'CHF'])
            ->end()
            ->with('Payment', ['class' => 'col-lg-6'])
                ->add('status', FieldDescriptionInterface::TYPE_ENUM, ['template' => 'admin/invoice/show_status.html.twig'])
                ->add('paidAt', null, ['label' => 'Paid on'])
            ->end();
    }

    protected function prePersist(object $object): void
    {
        $issuedAt = $object->getIssuedAt() ?? $this->clock->now();
        $object->setNumber($this->invoices->nextNumber($issuedAt));
        if (0.0 === (float) $object->getAmount() && null !== $object->getOrder()) {
            $object->setAmount($object->getOrder()->getTotal());
        }
        $this->preUpdate($object);
    }

    /**
     * A paid invoice without the date of the payment was paid today.
     */
    protected function preUpdate(object $object): void
    {
        if ($object->isPaid() && null === $object->getPaidAt()) {
            $object->setPaidAt($this->clock->now()->setTime(0, 0));
        }
    }
}
