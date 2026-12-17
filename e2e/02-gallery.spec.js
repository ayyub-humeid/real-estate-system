import { expect, test } from '@playwright/test';
import { Admin } from './helpers.js';

const COMPANY = process.env.E2E_EMAIL ?? 'admin@dar-alofok.com';
const PLATFORM = 'super@admin.com';

const COMPANY_PAGES = [
    '', 'projects', 'properties', 'property-acquisitions', 'units', 'unit-features', 'parties',
    'crm-kanban', 'leads', 'opportunities', 'crm-offers', 'unit-reservations', 'crm-follow-up-tasks', 'crm-activities', 'crm-pipelines', 'how-sales-work',
    'contracts', 'contract-templates', 'rent-roll', 'payments', 'expenses', 'maintenance-requests',
    'financial-report', 'collections-report', 'receivables-report', 'unit-inventory-report', 'expenses-report',
    'employees', 'tenants', 'shield/roles', 'locations', 'company-settings', 'company-subscription-overview',
];
// Opened from the newest row of each list.
const DETAILS = ['projects', 'property-acquisitions', 'units', 'contracts', 'unit-reservations', 'leads', 'payments'];
const PLATFORM_PAGES = ['', 'companies', 'plans', 'subscriptions', 'database-backups'];
const PHONE_PAGES = ['', 'units', 'contracts', 'crm-kanban', 'rent-roll'];

const label = (page) => page.replace('/', '-') || 'dashboard';
const numbered = (index, name) => `${String(index + 1).padStart(2, '0')}-${name}`;

for (const locale of ['en', 'ar']) {
    test(`every company screen opens (${locale})`, async ({ page }) => {
        const admin = new Admin(page);
        await admin.login(COMPANY, locale);
        for (const [index, url] of COMPANY_PAGES.entries()) {
            await test.step(url || 'dashboard', async () => {
                await admin.open(url);
                await expect(page.locator('html')).toHaveAttribute('dir', locale === 'ar' ? 'rtl' : 'ltr');
                await admin.shot(`${locale}/${numbered(index, label(url))}`);
            });
        }
        for (const [index, list] of DETAILS.entries()) {
            await test.step(`${list} details`, async () => {
                await admin.open(list);
                const links = await page.locator(`.fi-ta a[href*="/${list}/"]`).evaluateAll((all) => all.map((a) => a.href));
                const record = links.map((href) => href.match(/\/(\d+)(?:\/|$|\?)/)?.[1]).find(Boolean);
                expect(record, `${list} has a record to open`).toBeTruthy();
                await admin.open(`${list}/${record}`);
                await admin.shot(`${locale}/${numbered(COMPANY_PAGES.length + index, `${list}-details`)}`);
            });
        }
    });

    test(`platform owner screens open (${locale})`, async ({ page }) => {
        const admin = new Admin(page);
        await admin.login(PLATFORM, locale);
        for (const [index, url] of PLATFORM_PAGES.entries()) {
            await admin.open(url);
            await admin.shot(`${locale}/platform/${numbered(index, label(url))}`);
        }
    });
}

test('login screens', async ({ page }) => {
    const admin = new Admin(page);
    await page.goto('/admin/login');
    for (let i = 0; i < 2; i++) {
        await page.locator('.madar-login__language').click();
        await page.waitForTimeout(1500);
        const dir = await page.locator('.madar-login').getAttribute('dir');
        await admin.shot(`${dir === 'rtl' ? 'ar' : 'en'}/00-login`);
    }
});

test.describe('on a phone', () => {
    test.use({ viewport: { width: 390, height: 844 }, deviceScaleFactor: 2, isMobile: true, hasTouch: true });

    test('the main screens fit', async ({ page }) => {
        const admin = new Admin(page);
        await admin.login(COMPANY, 'ar');
        for (const [index, url] of PHONE_PAGES.entries()) {
            await admin.open(url);
            await admin.shot(`mobile/${numbered(index, label(url))}`);
        }
    });
});
