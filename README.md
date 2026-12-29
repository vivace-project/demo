# vivace-project/demo

The demo application of [Vivace](https://vivace-project.org/): the Vivace admin on Doctrine ORM with the AdminLTE theme,
the record lock, the audit trail, feature flags and HTML minification, filled with a year of data of a fictive Swiss
supplier of tools, site equipment and workwear for the building trade.

Vivace is a lean, independent open-source ecosystem for Symfony, built from selected Sonata components and maintained
for the long term. This application is its showcase, a reference for wiring the packages together, and a test that
they work together. It uses:

| Package | What it does here |
|---|---|
| `vivace-project/admin-bundle`, `admin-orm-bundle` | The admin of orders, customers, invoices, products, categories and users |
| `vivace-project/block-bundle` | The blocks of the dashboard, three of them the demo's own |
| `vivace-project/exporter` | The export of the lists as CSV, XLSX, ODS and JSON |
| `vivace-project/form-extensions`, `twig-extensions` | Date pickers, collections, flash messages |
| `vivace-project/adminlte-theme-bundle` | The look: AdminLTE 4 with Vivace's colors, filters under the column headers |
| `vivace-project/admin-lock-bundle` | Locks an order, customer, product or invoice while someone edits it |
| `vivace-project/audit-bundle` | Records every change of orders, customers and products: their history and the audit log |
| `vivace-project/feature-flag-bundle` | Two beta features for some users, or for everybody; the invoices admin as a whole |
| `vivace-project/html-min` | Minifies the HTML of the responses in the prod environment |

- [Screenshots](#screenshots)
- [A tour of the demo](#a-tour-of-the-demo)
- [Users](#users)
- [Requirements](#requirements)
- [Installation](#installation)
- [The demo data](#the-demo-data)
- [Trying the record lock](#trying-the-record-lock)
- [Switching feature flags](#switching-feature-flags)
- [The prod environment and HTML minification](#the-prod-environment-and-html-minification)
- [Where things are](#where-things-are)
- [Tests](#tests)
- [Not part of the demo yet](#not-part-of-the-demo-yet)
- [Contributing and security](#contributing-and-security)
- [License](#license)

---

## Screenshots

The dashboard in the light and the dark color mode:

<p>
  <img src="doc/screenshots/dashboard-light.png" width="49%"
       alt="The dashboard in the light color mode: stat boxes, the chart of the orders per week and the latest orders">
  <img src="doc/screenshots/dashboard-dark.png" width="49%"
       alt="The dashboard in the dark color mode: stat boxes, the chart of the orders per week and the latest orders">
</p>

The order list with the filters under the column headers, and an order that Marco is editing, as Anna sees it:

<p>
  <img src="doc/screenshots/order-list-light.png" width="49%"
       alt="The order list with the filters for number, customer, status and total under the column headers">
  <img src="doc/screenshots/order-edit-locked-light.png" width="49%"
       alt="The edit form of an order, disabled, with the message that marco has been editing it since a given time">
</p>

All screenshots are in [`doc/screenshots/`](doc/screenshots/), 1440 x 900 pixels, each page in the light and the dark
color mode (`<name>-light.png` and `<name>-dark.png`). `node bin/screenshots.mjs` takes them again; it needs Node and
Playwright with Chromium (`npm install --global playwright`, `npx playwright install chromium`) and resets the demo
data before and after:

| Name | Page |
|---|---|
| `login` | The login page with the demo users |
| `dashboard` | The dashboard: stat boxes, orders per week, latest orders, the admins, the beta block "Top products" |
| `order-list` | Sales › Orders with the filters under the column headers; the filters of the panel are switched off |
| `order-edit-general` | The form of order #10482, tab "General": the order and its items, the delivery beside them |
| `order-edit-locked` | Order #10476 while Marco edits it, as Anna sees it: the form is disabled until Marco is done |
| `product-list-mosaic` | Catalog › Products in the mosaic view |
| `sales-report` | The beta sales report in the nested menu Sales › Reports |

`node bin/screenshots.mjs --website <directory>` takes the screens of the Vivace website in the same way (dashboard,
order list, filters, order form, the order Marco edits and the entry of the audit log for an order that Anna marks as
shipped) in a viewport of 1600 x 900, as WebP at the website's 1280 x 720 pixels and twice that, for its
`static/images/screens/`.

## A tour of the demo

Log in as `anna` (password `demo`), the administrator; she sees everything.

### Dashboard

- **Stat boxes:** open orders, the revenue of the last 30 days in CHF, new customers of the last 30 days and overdue
  invoices. Three of them are Vivace's stats block, which counts the records of an admin with a filter; the revenue is
  a block of the demo, since it sums up. "More info" opens the list with the filter.
- **Orders per week:** a chart of the last twelve weeks, the current one highlighted; a block of the demo that draws
  SVG, without a JavaScript library.
- **Latest orders:** Vivace's preview block with the list fields of the order admin.
- **The admins** by menu group, with "Add new" and "List".
- **Top products** (beta): only for the users the feature flag `dashboard_top_products` targets, see
  [Switching feature flags](#switching-feature-flags).

### Sidebar and header

- Menu groups **Sales**, **Catalog** and **System** with icons, and an icon for each admin.
- A nested group **Sales › Reports**: "Overdue invoices" (the invoice list with a filter) and the beta "Sales report".
  Vivace's menu has two levels; a listener on its sidebar event adds the third one, which the theme renders.
- The **global search** at the top of the sidebar finds customers (by name, number, city, e-mail, postal code),
  orders by their reference, invoices by number, products by SKU or name, categories and users.
- The **breadcrumb** sits in the header bar, after the sidebar toggle (the theme's option `layout.breadcrumb: header`),
  so the page title, its tabs and actions share one line.
- In the header: the **language switch** (English, Deutsch), the fullscreen and color mode toggles (light, dark,
  automatic), and the **user menu** with the user's roles and the beta features they see.
- The sidebar collapses to an icon bar.

### Sales › Orders

- **The list** of the website's screenshots: 25 orders per page of 1,284, the newest first, sortable columns.
- **Filters under the column headers** (number, customer with an autocomplete, status with several values, total) and
  **in the panel** (order date with a date range picker, customer type, "ordered within", shipping method,
  reference).
- **The actions of a row** (show, edit, delivery note, delete) as icons with the label as tooltip, through Vivace's
  option `list_action_button_content: icon`; this applies to all lists.
- **Inline editing:** click a status badge to change it; the order is validated as in the form, so "Shipped" without
  a shipping date is refused.
- **Batch actions:** select orders and choose "Mark as shipped" (only paid orders are shipped, the others are left as
  they are) or "Delete".
- **Export** of the filtered list as CSV, XLSX, ODS (OpenDocument, for LibreOffice) or JSON. PhpSpreadsheet writes
  XLSX, OpenSpout ODS, keeping only the current row in memory (`config/packages/vivace_exporter.yaml`).
- **The form** in two tabs, as in the screenshot:
  - *General,* in two columns. In the wide one the order: the customer (autocomplete), the status (an enum), the order
    date (date and time picker) and the customer's reference; below it the items, an inline table of product
    (autocomplete by SKU or name), quantity and unit price, with "Add new" and a delete box per row. An empty unit
    price is the list price of the product; the total is summed up on saving. In the narrow column the delivery:
    shipping method, shipping date, tracking number and an internal note.
  - *Delivery address:* the **delivery address** as an embedded admin form; left empty, it is the customer's address.
- **The show page** in the groups of the form, with the items, their total and the invoice; its tab menu leads to the
  **delivery note**, a page to print (a custom action of the admin).
- **Revisions** (German "Versionen"), a button on the show and the edit page: every version of the order with who
  saved it and when, a version shown as the order was then, and two versions compared field by field. Customers and
  products have it as well.

### Sales › Customers

- **The form follows the customer type:** a company has a name, contact person and VAT number, a private customer a
  first and last name (Vivace's `ChoiceFieldMaskType`). Further: country, correspondence language, payment terms (radio
  buttons), discount (percent), credit limit (CHF), account manager.
- **The orders of a customer:** the number of orders in the list, the "Orders" tab of a customer and the link on its
  show page lead to `/admin/app/customer/{id}/order/list`, the order admin as a **child admin** of the customer. A new
  order there belongs to the customer.
- "Active" is editable in the list. The filter "New customers" is the one the dashboard counts.
- A customer with orders cannot be deleted; the page says to set it inactive instead.

### Sales › Invoices

- An overdue invoice shows its due date in red and the status "Overdue".
- **Mark as paid**, a custom action: the button on the show page and in the list asks first, then marks the invoice
  as paid today. It is refused while someone edits the invoice (the lock bundle's `RefuseWhileLocked`). The same as a
  **batch action** for several invoices.
- The form chooses the order in **the modal of Vivace's list widget** (`ModelListType`), with date pickers for the
  dates.
- The feature flag `invoicing` switches off the whole admin, for an installation that does its invoicing elsewhere (see
  [Switching feature flags](#switching-feature-flags)).

### Catalog › Products and Categories

- **Mosaic view:** the products as cards with a picture (switch between list and mosaic above the list). A product
  without an uploaded picture gets one drawn in the color of its category.
- **Picture upload** in the tab "Picture" of the form ([VichUploaderBundle](https://github.com/dustin10/VichUploaderBundle)):
  JPEG, PNG or WebP up to 2 MB, replaced by a new one or removed with the checkbox there. The file is stored under a
  name of its own in `public/uploads/<environment>/products/`; a file whose content is no such image is refused. The
  feature flag `product_picture_upload` switches it off (see "Switching feature flags").
- **Inline editing** of price, stock and "active"; a stock below 10 is marked, and the filter "Low stock" finds them.
- **The category** is chosen in a modal of the category list (`ModelListType`), the **accessories** with an
  autocomplete of several products (a many-to-many association).
- **Preview:** "Preview" in the product form shows the product card with the unsaved changes; accept or go back.
- **Categories** in two levels (sections and their categories), with a color picker and an editable position.

### System › Users

Only the administrator sees it. Roles as checkboxes, "enabled" (a disabled user cannot log in) and "pilot", the group
that gets the beta features; "pilot" and "enabled" are editable in the list. The password is hashed when the user is
saved.

### System › Audit log

Only the administrator sees it: every change of orders, customers and products in one list, also of records deleted
since, filterable by author, record, action, content and time. An entry shows who acted (the user, or the command for
the demo data) and every field before and after the change, the changed ones marked. Saving a form that leaves a price
alone records nothing: SQLite returns `99` for a price of `99.00`, which the audit bundle's option
`ignore_decimal_notation` treats as the same number.

### Everywhere

- **Roles:** Vivace's role security handler decides what each user sees and may do (see [Users](#users)); a page the
  role may not see answers "403", and the menu, buttons and inline editing leave out what it may not do.
- **Flash messages** after saving, deleting and the custom actions.
- **German:** the language switch shows the admin in German, Vivace's and the theme's texts as well as the demo's,
  with amounts and dates as Swiss users write them (an apostrophe as thousands separator, "5. Dez. 2026").
- **Login and error pages** on the theme's layouts.

## Users

All users have the password `demo`.

| User | Name | Role | Sees and does |
|---|---|---|---|
| `anna` | Anna Meier | Administrator, pilot | Everything, including the users, the audit log and both beta features |
| `marco` | Marco Bernasconi | Sales | Orders and customers; products, categories and invoices read-only |
| `sophie` | Sophie Rochat | Sales | As Marco; a second salesperson for trying the lock |
| `petra` | Petra Schneider | Accounting | Invoices; orders and customers read-only, without their history |
| `lukas` | Lukas Brunner | Catalog | Products and categories; the beta block "Top products" |
| `nina` | Nina Keller | Sales, disabled | Cannot log in |

The roles are in `config/packages/security.yaml`: each grants the roles that Vivace's role security handler asks for,
`ROLE_<ADMIN CODE>_<ACTION>`, for example `ROLE_ADMIN_ORDER_EDIT`.

## Requirements

- PHP 8.4 or newer with the extensions `intl` and `pdo_sqlite`
- [Composer](https://getcomposer.org/)
- Optionally the [Symfony CLI](https://symfony.com/download) for `symfony serve`

The demo runs on SQLite and needs no database server. Symfony 8.2 and the other dependencies come with
`composer install`.

## Installation

```bash
git clone https://github.com/vivace-project/demo.git vivace-demo
cd vivace-demo
composer install
php bin/console app:demo:reset
```

Then start a web server:

```bash
symfony serve
# or
php -S 127.0.0.1:8000 -t public
```

and open <http://127.0.0.1:8000>. The start page leads to the login.

`composer install` also installs the assets of the bundles into `public/bundles/`. If you leave out its scripts, run
`php bin/console assets:install public` yourself.

## The demo data

`php bin/console app:demo:reset` recreates the database schema (`var/data_dev.db`), loads the demo data, removes the
uploaded pictures and releases the record locks; it takes a few seconds. Run it again whenever you want to start over (`-n` skips the question), for
example every night on a public demo. The data is the same on every run; its dates count back from the day of
loading, so the demo always looks current.

| Records | |
|---|---|
| Users | 6 |
| Categories | 3 sections with 8 categories |
| Products | 61, such as "SKU-0907 Scaffolding set" and "SKU-3310 Laser level" |
| Customers | 150: 105 companies from all language regions of Switzerland and 45 private customers |
| Orders | 1,284 over the last year (#9199 to #10482), with about 2,700 items and a delivery address each |
| Invoices | About 1,200, for the paid and shipped orders; some open, some overdue |

Loading the data records the creation of every order, customer and product, with `app:demo:reset` as the author, so
each of them starts with one version in its history. The newest seven orders and their customers are those of the
screenshots on the Vivace website. Companies, people,
e-mail addresses (`.example`) and phone numbers are fictitious. The fixtures are in `src/DataFixtures`.

## Trying the record lock

The admin lock bundle is enabled for orders, customers, products and invoices (`config/packages/vivace_admin.yaml`,
`extensions`). Use two browsers, or a normal and a private window:

1. Log in as `anna` in the first browser and open an order to edit it.
2. Log in as `marco` (or `sophie`) in the second browser and open the same order. The form is disabled, with the
   message "anna has been editing this item since 10:15".
3. In the first browser, go back to the list (or close the tab). A few seconds later the second browser's form opens
   for editing by itself, with the current version of the order.

More to try:

- While `anna` edits an invoice, `petra` cannot "Mark as paid" it: the action is refused with the same message.
- While `anna` edits an order, `marco` selects it and others in the list and runs "Mark as shipped": the locked order
  is skipped.
- `anna` in a second browser sees her own lock with a link to take the order over from there.
- The lock belongs to the record, not to the admin: an order opened through its customer (`Customers › Orders`) is
  locked for the order admin as well.

The page keeps its lock with a heartbeat every 10 seconds; a lock whose page was closed without releasing it ends after
two minutes (`config/packages/vivace_admin_lock.yaml`). The locks are kept in the cache pool `app.locks`
(`config/packages/cache.yaml`).

## Switching feature flags

The flags are in `config/packages/vivace_feature_flag.yaml`, each with its default in `enabled`:

| Flag | What it switches | On for |
|---|---|---|
| `sales_report` | The sales report (`Sales › Reports › Sales report`) with its CSV download | The group `pilot` (users marked as "pilot", Anna) |
| `dashboard_top_products` | The dashboard block "Top products" | The role `ROLE_CATALOG` (Lukas, and Anna through the role hierarchy) |
| `product_picture_upload` | The upload of product pictures (the tab "Picture" of the product form) | Everybody, except in the prod environment |
| `invoicing` | The whole invoices admin (`Sales › Invoices`), for an installation that does its invoicing elsewhere | Everybody |

To switch a flag on or off for everybody, set it in `APP_FEATURES` in `.env.local`, a JSON object of flag names and
`true` or `false`, which the bundle reads through its option `json_env`:

```dotenv
APP_FEATURES='{"sales_report":true,"dashboard_top_products":true}'
```

A flag that `APP_FEATURES` does not name keeps its default. The users, roles and groups of a flag keep it while the
variable switches it off: `{"sales_report":false}` leaves the report to the pilots. A value other than `true` or `false`
is an error on the pages that check a flag, a name that is no flag is ignored, and `php bin/console debug:feature-flags`
shows the flags with their values in the environment and warns about such names.

The picture upload is off in the prod environment, because a demo there may be public: everybody can log in with the
users above, and an upload would put any picture on the demo's domain. The flag is `true` in the configuration and
`false` below `when@prod`. Without the flag the form has no file field, and a file that a request sends anyway is not
stored. To allow uploads in prod, name the flag in `APP_FEATURES` (`{"product_picture_upload":true}`); to switch them
off in dev, set it to `false`.

To give a single user the sales report, tick "Pilot" for the user in `System › Users`. A flag that is off answers with
404: the report page through the controller attribute `#[FeatureEnabled]` (`src/Controller/SalesReportController.php`),
its CSV download through the route default `_feature_enabled` (`config/routes.yaml`). The menu entry
(`src/EventListener/SidebarMenuListener.php`) and the block (`src/Block/TopProductsBlockService.php`) ask the feature
flag manager in PHP; the user menu lists the beta features with `feature_enabled()` in Twig
(`templates/admin/layout.html.twig`). The group `pilot` comes from the demo's context provider
(`src/Feature/FeatureContextProvider.php`). A flag does not replace access control: the catalog role does not get the
sales report even when the flag is on for everybody, because it may not see the orders.

The same attribute on an admin class switches off a whole admin. With `APP_FEATURES='{"invoicing":false}'`, the
invoices admin (`#[FeatureEnabled]` on `src/Admin/InvoiceAdmin.php`) grants nothing, not even to the administrator, so
the menu, the list of the admins on the dashboard, the search and the pages of an order leave it out (an order shows no
link to its invoice), and its pages, "Mark as paid" included, answer 404. The menu entry "Overdue invoices"
(`src/EventListener/SidebarMenuListener.php`) and the stat box of the same name (`templates/block/stats.html.twig`) ask
the admin whether the user may see its list, because Vivace's stats block shows its number to everybody. The flag
closes the admin, not the data: the invoices stay in the database.

## The prod environment and HTML minification

In the prod environment the HTML of every page is minified by HtmlMin's response listener: `.env.prod` sets
`HTML_MINIFY=1`, and `config/services.yaml` registers the listener with `%env(bool:HTML_MINIFY)%`. To run the demo in
the prod environment:

```bash
echo 'APP_ENV=prod' >> .env.local
echo "APP_SECRET=$(php -r 'echo bin2hex(random_bytes(16));')" >> .env.local
php bin/console cache:clear
php bin/console app:demo:reset -n
```

The prod environment has its own database (`var/data_prod.db`), the theme's error pages instead of Symfony's
exception pages, and no web profiler. Remove `APP_ENV=prod` from `.env.local` to go back to the dev environment.

## Running the demo with Docker

The `Dockerfile` builds the demo into one image with [FrankenPHP](https://frankenphp.dev), PHP in the web server
Caddy. On a server or a VM with Docker, whose domain points to it and whose ports 80 and 443 are open:

```bash
git clone https://github.com/vivace-project/demo.git vivace-demo
cd vivace-demo
SERVER_NAME=demo.example.org docker compose up -d --build
```

FrankenPHP gets the certificate for the domain from Let's Encrypt and keeps it in the volume `caddy_data`. The
container runs the prod environment and loads the demo data when it starts and again every two hours
(`DEMO_RESET_INTERVAL` in seconds, `0` for never), so what visitors change goes away again; the database, the sessions
and the record locks live only in the container. Everybody can log in with the users above, and in a public demo they
see each other's changes until the next reset. Without `APP_SECRET`, the container makes a random one.

To try the image on a machine without a domain, with plain HTTP:

```bash
SERVER_NAME=:80 docker compose up --build
```

and open <http://localhost>.

## Where things are

| Place | Content |
|---|---|
| `config/packages/vivace_admin.yaml` | Title, dashboard groups and blocks, role security handler, lock extension, label strategy, layout |
| `config/services.yaml` | The admins with their tags (code, group, label, menu icon), HtmlMin's listener, SQLite's foreign keys |
| `config/packages/security.yaml` | Login form, user provider, the roles and what they grant |
| `config/packages/vivace_adminlte_theme.yaml` | Skin, colors, logo and filters of the theme |
| `config/packages/vivace_admin_orm.yaml` | The demo's templates for dates and amounts in every list and show page |
| `config/packages/vivace_audit.yaml` | The audit trail; the audited entities implement `AuditInterface` (`src/Entity/`) |
| `config/packages/vich_uploader.yaml` | Where the uploaded product pictures go and how they are named |
| `src/Admin/` | The admins; `CustomerOrderAdmin` is the child admin, `SentenceCaseLabelStrategy` makes the labels |
| `src/Controller/Admin/` | Custom actions (mark as paid, delivery note), batch actions, the guard against deleting referenced records |
| `src/Block/` | The dashboard blocks of the demo: revenue, orders per week, top products |
| `src/DataFixtures/` | The demo data; `DemoData` has the curated lists |
| `src/Command/DemoResetCommand.php` | `app:demo:reset` |
| `templates/admin/` | The layout (language switch, user menu) and the field templates of the admins |
| `translations/` | The German texts of the demo |

## Tests

```bash
vendor/bin/phpunit               # functional tests; they load the demo data into var/data_test.db first
vendor/bin/phpstan analyse
php-cs-fixer fix --dry-run --diff
```

The functional tests log in as each user and cover the dashboard, every admin's list, filters, show page, forms,
saving and export, the custom and batch actions, the roles, the record lock with two users, the history and the audit
log, the feature flags on and off, German, and the minified HTML.

## Not part of the demo yet

The screenshots on the Vivace website show one thing this demo does not have yet, because its package does not exist
yet: **Messenger Insight**, with the stat box "Failed messages" of the dashboard, a planned bundle for Symfony
Messenger.

## Contributing and security

Issues and pull requests are welcome in this repository, see [CONTRIBUTING.md](CONTRIBUTING.md). Please report
security issues privately, see [.github/SECURITY.md](.github/SECURITY.md).

## License

MIT, see [LICENSE](LICENSE).
