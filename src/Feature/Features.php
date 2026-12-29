<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Feature;

/**
 * The names of the feature flags (config/packages/vivace_feature_flag.yaml). Code refers to them through these
 * constants, so that a misspelled or removed name is a PHP error instead of a feature that is silently off.
 */
final class Features
{
    /** The sales report page and its CSV download, with the entry in the menu. */
    public const SALES_REPORT = 'sales_report';

    /** The dashboard block "Top products". */
    public const DASHBOARD_TOP_PRODUCTS = 'dashboard_top_products';

    /** Uploading a picture of a product in its form; not a beta, but off where the demo is public. */
    public const PRODUCT_PICTURE_UPLOAD = 'product_picture_upload';

    /** The invoices admin (App\Admin\InvoiceAdmin); not a beta, but a module that an installation may do without. */
    public const INVOICING = 'invoicing';

    /**
     * The beta features with their labels, as the user menu lists them.
     */
    public const BETA = [
        self::SALES_REPORT           => 'Sales report',
        self::DASHBOARD_TOP_PRODUCTS => 'Top products on the dashboard',
    ];
}
