import { expect, test } from '@playwright/test';
import { Admin } from './helpers.js';

const ADMIN = process.env.E2E_EMAIL ?? 'admin@dar-alofok.com';

const templates = {
    lease: {
        name: 'عقد إيجار سكني موحد',
        body: 'تم الاتفاق بين {{parties}} على تأجير الوحدة رقم {{unit_number}} في العقار {{property_name}}.',
        clauses: [
            ['مدة الإيجار وسداد الأجرة', 'تسدد الأجرة في مواعيدها المبينة في جدول الدفعات المرفق بهذا العقد.'],
            ['صيانة الوحدة', 'يلتزم المؤجر بأعمال الصيانة الأساسية، ويلتزم المستأجر بالمحافظة على الوحدة ومرافقها.'],
        ],
    },
    sale: {
        name: 'عقد بيع وحدة سكنية',
        body: 'تم الاتفاق بين {{parties}} على بيع الوحدة رقم {{unit_number}} في العقار {{property_name}}.',
        clauses: [
            ['الثمن وطريقة السداد', 'يلتزم المشتري بسداد الثمن المتفق عليه بالعملة المبينة في هذا العقد.'],
            ['التسليم ونقل الملكية', 'تسلم الوحدة وتنقل ملكيتها إلى المشتري بعد سداد كامل الثمن.'],
        ],
    },
};

// New numbers each run, so the suite can be repeated on the same database.
const run = String(Date.now()).slice(-6);
const rentUnit = `A-${run.slice(-4)}`;
const saleUnit = `B-${run.slice(-4)}`;
const tenant = `سارة بنت محمد العتيبي ${run.slice(-3)}`;
const buyer = `خالد بن سعد القحطاني ${run.slice(-3)}`;

test('the whole business journey, with three currencies', async ({ page }) => {
    const admin = new Admin(page);
    let step = 0;
    const shot = (name) => admin.shot(`journey/${String(++step).padStart(2, '0')}-${name}`);

    await test.step('a wrong password is refused, the right one signs in', async () => {
        await admin.login(ADMIN, 'ar', 'not-the-password');
        await expect(page).toHaveURL(/login/);
        await expect(page.locator('.fi-fo-field-wrp-error-message')).toBeVisible();
        await admin.login(ADMIN, 'ar');
        // A slow local server can take over 20 s to redirect, so wait for the dashboard explicitly.
        await page.waitForURL((url) => !url.pathname.includes('/login'), { timeout: 60_000 });
        await admin.open('');
        await shot('dashboard');
    });

    await test.step('the company works in Saudi riyals', async () => {
        await admin.open('company-settings');
        await page.locator('a[href*="/company-settings/"][href$="/edit"]').first().click();
        await page.waitForURL(/company-settings\/\d+\/edit/);
        await admin.settle();
        await admin.pick('data.currency', 'SAR');
        await admin.field('data.currency').scrollIntoViewIfNeeded();
        await shot('company-currency');
        await admin.save();
    });

    await test.step('the lease and sale templates have their legal clauses', async () => {
        for (const [type, template] of Object.entries(templates)) {
            await admin.open(`contract-templates?tableSearch=${encodeURIComponent(template.name)}`);
            if (await page.locator('.fi-ta-row').count()) {
                // Already set up by an earlier run.
                const link = await page.locator('.fi-ta-row a[href*="/contract-templates/"]').first().getAttribute('href');
                await admin.open(`contract-templates/${link.match(/contract-templates\/(\d+)/)[1]}?activeRelationManager=0`);
                await shot(`${type}-template`);
                continue;
            }
            await admin.open('contract-templates/create');
            await admin.fill('data.name', template.name);
            await admin.pick('data.contract_type', type);
            await admin.save();
            await admin.open(`contract-templates/${admin.recordId()}?activeRelationManager=0`);
            await admin.action('create');
            await page.locator('trix-editor').click();
            await page.keyboard.insertText(template.body);
            for (const [index, [title, text]] of template.clauses.entries()) {
                const field = (name) => page.locator(`[id^="mountedTableActionsData.0.clauses."][id$=".${name}"]`).nth(index);
                if (index > 0) {
                    await page.locator('[wire\\:click*="clauses"][wire\\:click*="\'add\'"]').last().click();
                    await admin.settle();
                }
                await field('title').fill(title);
                await field('text').fill(text);
            }
            await shot(`${type}-template`);
            await admin.confirm();
        }
    });

    const createUnit = async (number, fields) => {
        await admin.open('units/create');
        await admin.expectPicked('data.rent_currency', 'SAR');
        await admin.expectPicked('data.sale_currency', 'SAR');
        await admin.pick('data.property_id', 'برج الأفق', 'text');
        await admin.fill('data.unit_number', number);
        await admin.pick('data.type', 'apartment');
        for (const [field, value] of Object.entries(fields)) {
            await (field.endsWith('currency') ? admin.pick(`data.${field}`, value) : admin.fill(`data.${field}`, value));
        }
        await admin.fill('data.bedrooms', 3);
        await admin.fill('data.bathrooms', 2);
        await admin.fill('data.actual_area', 165);
        await admin.pick('data.area_unit', 'm2');
        await shot(`new-unit-${fields.rent_price ? 'for-rent' : 'for-sale'}`);
        await admin.save();
        const id = admin.recordId();

        await admin.open(`units?tableSearch=${number}`);
        await admin.action('changeStatus', id);
        await admin.pick('mountedTableActionsData.0.status', 'ready');
        await admin.confirm();
        return id;
    };

    await test.step('two units are added: one for rent in riyals, one for sale in dollars', async () => {
        await createUnit(saleUnit, { sale_price: 385000, sale_currency: 'USD' });
        const id = await createUnit(rentUnit, { rent_price: 6500 });
        await shot('unit-ready');

        await admin.action('quickRent', id);
        await admin.expectPicked('mountedTableActionsData.0.currency', 'SAR');
        await expect(admin.field('mountedTableActionsData.0.rent_amount')).toHaveValue(/^6500/);
        await admin.action('mountedTableActionsData.0.tenant_party_id', 'createOption');
        await admin.fill('mountedFormComponentActionsData.0.name', tenant);
        await admin.fill('mountedFormComponentActionsData.0.phone', `05${run}12`);
        await admin.confirm();
        await admin.pick('mountedTableActionsData.0.template_version_id', templates.lease.name, 'text');
        await admin.field('mountedTableActionsData.0.signed').click();
        await admin.settle();
        await shot('quick-rent');
        await admin.confirm();
    });

    let lease;
    await test.step('the lease is active, has its rent schedule, and takes a payment in riyals', async () => {
        await page.waitForURL(/contracts\/\d+/);
        await admin.settle();
        lease = admin.recordId();
        await expect(page.locator('body')).toContainText(tenant);
        await shot('lease-contract');

        await admin.open(`contracts/${lease}?activeRelationManager=4`);
        await expect(page.locator('.fi-ta')).toContainText('78,000');
        await page.locator('[wire\\:click*="recordPayment"]:visible').first().click();
        await admin.settle();
        await expect(admin.field('mountedTableActionsData.0.currency')).toHaveValue('SAR');
        await admin.pick('mountedTableActionsData.0.party_id', tenant, 'text');
        await admin.pick('mountedTableActionsData.0.single_installment_id', '6500', 'text');
        await admin.pick('mountedTableActionsData.0.payment_method', 'bank_transfer');
        await shot('record-rent-payment');
        await admin.confirm();
        await shot('rent-schedule');
        await admin.open(`contracts/${lease}?activeRelationManager=5`);
        await expect(page.locator('.fi-ta')).toContainText('6,500');
        await shot('rent-payment-received');
    });

    await test.step('a customer enters the CRM', async () => {
        await admin.open('leads/create');
        await admin.fill('data.name', buyer);
        await admin.fill('data.phone', `05${run}34`);
        await admin.fill('data.email', `khaled.${run}@example.com`);
        await admin.pick('data.source', 'website');
        await shot('new-lead');
        await admin.save();

        await admin.open('parties/create');
        await admin.pick('data.type', 'person');
        await admin.fill('data.name', buyer);
        await admin.fill('data.phone', `05${run}34`);
        await admin.save();
    });

    await test.step('the sale unit is reserved in dollars and the reservation approved', async () => {
        await admin.open('unit-reservations/create');
        await admin.expectPicked('data.currency', 'SAR');
        await admin.pick('data.customer_party_id', buyer, 'text');
        await admin.pick('data.unit_id', saleUnit, 'text');
        await admin.pick('data.transaction_type', 'sale');
        await admin.fill('data.agreed_amount', 385000);
        await admin.pick('data.currency', 'USD');
        await admin.fill('data.down_payment_amount', 38500);
        await admin.pick('data.payment_method', 'bank_transfer');
        await shot('new-reservation');
        await admin.save();

        await admin.open(`unit-reservations/${admin.recordId()}`);
        await admin.action('send');
        await admin.confirm();
        await admin.action('approve');
        await admin.confirm();
        await shot('reservation-active');
    });

    await test.step('the reservation becomes a sale contract, reviewed and printed', async () => {
        await admin.action('create_contract');
        await admin.pick('mountedActionsData.0.template_version_id', templates.sale.name, 'text');
        await shot('contract-from-reservation');
        await admin.confirm();
        await page.waitForURL(/contracts\/\d+/);
        await admin.settle();
        await admin.action('submit');
        await admin.confirm();
        await admin.action('approve');
        await admin.confirm();
        await shot('sale-contract-approved');
        await admin.action('generateOfficialPdf');
        await admin.confirm();
        const contract = admin.recordId();
        await admin.open(`contracts/${contract}?activeRelationManager=0`);
        await expect(page.locator('.fi-ta')).toContainText('385,000');
        await shot('sale-contract-in-dollars');
        await admin.open(`contracts/${contract}?activeRelationManager=1`);
        await shot('sale-contract-pdf');
    });

    await test.step('a maintenance request and an expense in a third currency', async () => {
        await admin.open('maintenance-requests/create');
        await admin.pick('data.unit_id', rentUnit, 'text');
        await admin.fill('data.title', 'صيانة مكيف غرفة المعيشة');
        await admin.fill('data.description', 'المكيف لا يبرد بالشكل المطلوب، ويحتاج إلى فحص وتعبئة غاز.');
        await admin.pick('data.priority', 'high');
        await admin.fill('data.estimated_cost', 450);
        await shot('new-maintenance-request');
        await admin.save();

        await admin.open('expenses/create');
        await admin.expectPicked('data.currency', 'SAR');
        await admin.pick('data.category', 'software');
        await admin.fill('data.title', 'اشتراك برنامج التصميم الهندسي');
        await admin.fill('data.amount', 120);
        await admin.pick('data.currency', 'EUR');
        await admin.pick('data.status', 'paid');
        await admin.pick('data.payment_method', 'bank_transfer');
        await shot('new-expense-in-euro');
        await admin.save();
    });

    await test.step('reports show each currency on its own', async () => {
        await admin.open('rent-roll');
        await expect(page.locator('.fi-ta')).toContainText(tenant);
        await shot('rent-roll');
        await admin.open('collections-report');
        await expect(page.locator('main')).toContainText('SAR');
        await expect(page.locator('main')).toContainText('USD');
        await shot('collections-by-currency');
        await admin.open('expenses-report');
        await expect(page.locator('main')).toContainText('€');
        await shot('expenses-by-currency');
        await admin.open('receivables-report');
        await expect(page.locator('main')).toContainText('71,500.00 SAR');
        await shot('open-balances');
    });
});
