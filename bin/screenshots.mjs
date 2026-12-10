/*
 * Screenshots of the demo in the light and the dark color mode: those of the README, or those of the Vivace website.
 *
 *   node bin/screenshots.mjs [only]
 *   node bin/screenshots.mjs --website <directory> [only]
 *
 * The README's go to doc/screenshots/: each page at 1440 x 900 as <name>-light.png and <name>-dark.png. The website's
 * go to the given directory (the website's static/images/screens/): each motif in a viewport of 1600 x 900, which shows
 * more of a page than the 1280 x 720 pixels of the website's images, at the device scale factors 0.8 and 1.6, so the
 * files have the 1280 x 720 and 2560 x 1440 pixels the website expects. They are WebP, <name>.webp and <name>@2x.webp
 * in the light color mode, <name>-dark.webp and <name>-dark@2x.webp in the dark one. Playwright takes screenshots as
 * PNG or JPEG only; Chromium encodes the WebP files (a canvas in a blank page), so they need no other tool.
 *
 * "only" limits the run to the files whose name contains it, e.g. "dashboard", "-dark" or "@2x". The demo has no Node
 * dependencies of its own, so Playwright is installed outside of it, globally or in a directory named by NODE_PATH:
 *
 *   npm install --global playwright
 *   npx playwright install chromium
 *
 * The script resets the demo data of the dev environment (app:demo:reset), serves the demo with PHP's built-in web
 * server on port 8765 (PORT changes it), takes the screenshots logged in as anna and resets the data again, which also
 * releases the record locks it takes. The web debug toolbar is hidden in the screenshots.
 */
import { execFileSync, spawn } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import { createRequire } from 'node:module';
import { delimiter } from 'node:path';
import { setTimeout as sleep } from 'node:timers/promises';

const WEBSITE = process.argv[2] === '--website';
if (WEBSITE && !process.argv[3]) {
    console.error('Usage: node bin/screenshots.mjs --website <directory> [only]');
    process.exit(2);
}
const OUT = WEBSITE ? process.argv[3] : 'doc/screenshots';
const ONLY = (WEBSITE ? process.argv[4] : process.argv[2]) ?? '';
const PORT = Number(process.env.PORT ?? 8765);
const BASE = `http://127.0.0.1:${PORT}`;
const VIEWPORT = WEBSITE ? { width: 1600, height: 900 } : { width: 1440, height: 900 };
const SCALES = WEBSITE ? [0.8, 1.6] : [1];
const MODES = ['light', 'dark'];
// gives about 45 to 70 KB at scale 1 and 110 to 170 KB at scale 2, like the website's other images
const WEBP_QUALITY = 0.9;

// the order of the edit form (#10482) and the one marco keeps locked (#10476); every reset loads the same records
const ORDER = 1284;
const LOCKED_ORDER = 1278;
// the paid order #10480, which the website's motif of the audit log marks as shipped
const SHIPPED_ORDER = 1282;

const HIDE = '.sf-toolbar, [id^="sfwdt"], .sf-minitoolbar { display: none !important; }';

/**
 * Playwright from the global packages or from NODE_PATH: an ES module does not look there by itself.
 */
function playwright() {
    const require = createRequire(import.meta.url);
    const paths = [process.cwd(), ...(process.env.NODE_PATH ?? '').split(delimiter).filter(Boolean)];
    try {
        paths.push(execFileSync('npm', ['root', '--global'], { encoding: 'utf8' }).trim());
    } catch {
        // without npm only the other paths count
    }
    try {
        return require(require.resolve('playwright', { paths }));
    } catch {
        console.error('Playwright not found. Install it with: npm install --global playwright && npx playwright install chromium');
        process.exit(2);
    }
}

const runConsole = (...args) => execFileSync('php', ['bin/console', ...args, '--no-interaction'], { stdio: 'inherit' });

// the filters the panel shows from the start, switched off in its dropdown: the list then starts at the top
const hidePanelFilters = async (page) => {
    const toggle = page.locator('.dropdown-toggle').filter({ hasText: 'Filters' }).first();
    const shown = page.locator('.vivace-toggle-filter.active');
    for (let i = 0; i < 5 && await shown.count() > 0; i++) {
        if (!await shown.first().isVisible()) {
            await toggle.click();
        }
        await shown.first().click();
    }
    await page.keyboard.press('Escape');
    if (await page.locator('.dropdown-menu.show').count() > 0) {
        await toggle.click();
    }
};

// a group of the sidebar opened, as a click on it does; the page's own group opens by itself
const openMenuGroup = (group) => async (page) => {
    const link = page.locator(`.app-sidebar [data-adminlte4-group="${group}"] > .nav-link`);
    await link.click();
    await page.locator(`.app-sidebar [data-adminlte4-group="${group}"] > .nav-link[aria-expanded="true"]`).waitFor();
};

// the panel's filters filled in and applied: the business customers' orders of the last 30 days
const filterBusinessOfLast30Days = async (page) => {
    // the date picker's format in English, "Nov 5, 2026"
    const day = (daysAgo) => new Date(Date.now() - daysAgo * 86_400_000)
        .toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
    await page.selectOption('#filter_customer__type_value', 'business');
    await page.fill('#filter_orderDate_value_start', day(30));
    await page.fill('#filter_orderDate_value_end', day(0));
    await Promise.all([
        page.waitForURL((url) => url.searchParams.has('filter[orderDate][value][start]')),
        page.click('[data-vivace-filter-target="submitter"]'),
    ]);
};

// the newest orders from #10471 on, with the filter under the column "Number" (the operator "greater or equal", 1 as
// NumberOperatorType::TYPE_GREATER_EQUAL, comes from the URL; the row of filters shows the value only): a dozen rows,
// so the list's footer with the batch actions, the download and the pager fits into the viewport's 900 pixels
const NEWEST_ORDERS = `/admin/app/order/list?${new URLSearchParams({ 'filter[number][type]': '1', 'filter[number][value]': '10471' })}`;

// The paid order marked as shipped in its form, then the newest entry of the audit log: that change, with the state
// before and after. Only the first run changes the order, the later ones find it shipped.
const shipAndOpenAuditEntry = async (page) => {
    const status = page.locator('select[id$="_status"]');
    if ('shipped' !== await status.inputValue()) {
        await status.evaluate((select) => select.tomselect.setValue('shipped'));
        // twenty minutes ago in the date picker's format in English, "Dec 10, 2026, 4:05 PM", to the minute like the
        // form; from PHP, because the demo's dates are in PHP's time zone, not necessarily in the one of Node
        const shippedAt = execFileSync('php', ['-r', 'echo date("M j, Y, g:i A", time() - 20 * 60);'], { encoding: 'utf8' });
        await page.fill('input[id$="_shippedAt"]', shippedAt);
        await page.fill('input[id$="_trackingNumber"]', '99.00.480512.33816');
        await page.click('button[name="btn_update_and_edit"]');
        await page.locator('.alert-success').waitFor();
    }
    await page.goto(`${BASE}/admin/audit-log/list`);
    await page.goto(BASE + await page.locator('table tbody tr').first().locator('a[href$="/show"]').getAttribute('href'));
};

// [file name, path, options]; a motif with "changes" changes data, so it comes after all the others
const PAGES = WEBSITE ? [
    ['dashboard', '/admin/dashboard', { action: openMenuGroup('sales') }],
    ['list', NEWEST_ORDERS, { action: hidePanelFilters }],
    ['filters', '/admin/app/order/list', { action: filterBusinessOfLast30Days }],
    ['form', `/admin/app/order/${ORDER}/edit`],
    ['lock', `/admin/app/order/${LOCKED_ORDER}/edit`, { lockedBy: 'marco' }],
    ['history', `/admin/app/order/${SHIPPED_ORDER}/edit`, { action: shipAndOpenAuditEntry, changes: true }],
] : [
    ['login', '/login', { anonymous: true }],
    ['dashboard', '/admin/dashboard'],
    ['order-list', '/admin/app/order/list', { action: hidePanelFilters }],
    ['order-edit-general', `/admin/app/order/${ORDER}/edit`],
    ['order-edit-locked', `/admin/app/order/${LOCKED_ORDER}/edit`, { lockedBy: 'marco' }],
    ['product-list-mosaic', '/admin/app/product/list?_list_mode=mosaic'],
    ['sales-report', '/admin/sales-report'],
];

const fileName = (name, mode, scale) => WEBSITE
    ? `${name}${'dark' === mode ? '-dark' : ''}${scale > 1 ? '@2x' : ''}.webp`
    : `${name}-${mode}.png`;

async function newContext(browser, mode, scale) {
    const context = await browser.newContext({ viewport: VIEWPORT, deviceScaleFactor: scale, colorScheme: mode, locale: 'en-US', userAgent });
    // the theme keeps the user's choice in localStorage; an explicit mode shows its icon in the header's toggle
    await context.addInitScript((value) => {
        try {
            window.localStorage.setItem('vivace-theme-color-mode', value);
        } catch {
            // no storage on about:blank
        }
    }, mode);

    return context;
}

async function logIn(context, user) {
    const page = await context.newPage();
    await page.goto(`${BASE}/login`);
    await page.fill('#username', user);
    await page.fill('#password', 'demo');
    await Promise.all([page.waitForURL(/\/admin\/dashboard/), page.click('button[type="submit"]')]);
    await page.close();
}

async function settle(page) {
    await page.waitForLoadState('networkidle');
    await page.evaluate(() => document.fonts.ready);
    // pointer and focus away: no hover state, no focus ring (the login form focuses its first field)
    await page.mouse.move(VIEWPORT.width / 2 + 200, 20);
    await page.evaluate(() => document.activeElement?.blur());
    await sleep(700);
}

/**
 * A PNG as WebP, encoded by Chromium in the blank page "encoder".
 */
async function webp(encoder, png) {
    const url = await encoder.evaluate(async ({ data, quality }) => {
        const image = new Image();
        image.src = `data:image/png;base64,${data}`;
        await image.decode();
        const canvas = document.createElement('canvas');
        canvas.width = image.naturalWidth;
        canvas.height = image.naturalHeight;
        canvas.getContext('2d').drawImage(image, 0, 0);

        return canvas.toDataURL('image/webp', quality);
    }, { data: png.toString('base64'), quality: WEBP_QUALITY });
    // a browser without a WebP encoder answers with PNG
    if (!url.startsWith('data:image/webp;')) {
        throw new Error('This Chromium cannot encode WebP.');
    }

    return Buffer.from(url.slice(url.indexOf(',') + 1), 'base64');
}

async function shoot(page, file, encoder) {
    const mode = await page.evaluate(() => document.documentElement.getAttribute('data-bs-theme'));
    const png = await page.screenshot({ style: HIDE, animations: 'disabled', caret: 'hide' });
    const image = encoder ? await webp(encoder, png) : png;
    writeFileSync(`${OUT}/${file}`, image);
    console.log(`${file} (${mode}, ${Math.round(image.length / 1024)} KB)`);
}

async function serve() {
    const server = spawn('php', ['-S', `127.0.0.1:${PORT}`, '-t', 'public'], { stdio: 'ignore' });
    for (let i = 0; i < 50; i++) {
        try {
            await fetch(`${BASE}/login`);

            return server;
        } catch {
            await sleep(100);
        }
    }
    server.kill();
    throw new Error(`The web server on port ${PORT} did not start.`);
}

const { chromium } = playwright();
mkdirSync(OUT, { recursive: true });
runConsole('app:demo:reset');
const server = await serve();
const browser = await chromium.launch();
// the audit log records the browser of a change: Chromium's own, without "Headless"
const probe = await browser.newPage();
const userAgent = (await probe.evaluate(() => navigator.userAgent)).replace('HeadlessChrome', 'Chrome');
await probe.close();
const failures = [];

try {
    const encoder = WEBSITE ? await browser.newPage() : null;
    // the motifs that change data last, in every color mode and scale, so that the others show the data as loaded
    const runs = [false, true].flatMap((changes) => MODES.flatMap((mode) => SCALES.map((scale) => ({ changes, mode, scale }))));
    for (const { changes, mode, scale } of runs) {
        const files = PAGES.filter(([, , options = {}]) => changes === Boolean(options.changes))
            .map(([name]) => fileName(name, mode, scale))
            .filter((file) => file.includes(ONLY));
        if (0 === files.length) {
            continue;
        }
        const anonymous = await newContext(browser, mode, scale);
        const anna = await newContext(browser, mode, scale);
        await logIn(anna, 'anna');

        for (const [name, path, { anonymous: isAnonymous = false, action = null, lockedBy = null } = {}] of PAGES) {
            const file = fileName(name, mode, scale);
            if (!files.includes(file)) {
                continue;
            }
            let other = null;
            try {
                if (lockedBy) {
                    other = await newContext(browser, mode, scale);
                    await logIn(other, lockedBy);
                    const holder = await other.newPage();
                    await holder.goto(BASE + path);
                    await settle(holder);
                }
                const page = await (isAnonymous ? anonymous : anna).newPage();
                await page.goto(BASE + path);
                await settle(page);
                if (action) {
                    await action(page);
                    await settle(page);
                }
                await shoot(page, file, encoder);
                await page.close();
            } catch (error) {
                failures.push(`${file}: ${error.message.split('\n')[0]}`);
            } finally {
                await other?.close();
            }
        }
        await anonymous.close();
        await anna.close();
    }
} finally {
    await browser.close();
    server.kill();
    runConsole('app:demo:reset');
}

if (failures.length > 0) {
    console.error(`\n${failures.length} screenshot(s) failed:\n${failures.join('\n')}`);
    process.exitCode = 1;
}
