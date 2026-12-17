import { expect } from '@playwright/test';
import fs from 'node:fs';
import path from 'node:path';

const SHOTS = path.resolve('demo-screenshots');

/** Drives a Filament page by field id and action name, so it works in Arabic and English alike. */
export class Admin {
    constructor(page) {
        this.page = page;
        this.pending = 0;
        const isLivewire = (r) => r.url().includes('/livewire/update');
        // Laravel Herd adds its own badge to local sites; it does not belong in a demo picture.
        page.route('**/herd-studio/**', (route) => route.abort());
        page.on('request', (r) => isLivewire(r) && this.pending++);
        page.on('requestfinished', (r) => isLivewire(r) && this.pending--);
        page.on('requestfailed', (r) => isLivewire(r) && this.pending--);
    }

    /** Wait until Livewire has nothing left to send or receive. */
    async settle() {
        for (let quiet = 0; quiet < 4; ) {
            await this.page.waitForTimeout(100);
            quiet = this.pending > 0 ? 0 : quiet + 1;
        }
    }

    async login(email, locale, password = 'password') {
        await this.page.goto('/admin/login');
        const language = this.page.locator('.madar-login__language');
        await language.waitFor();
        // Always switch at least once: only an explicit choice is saved on the user.
        do {
            const before = await this.page.locator('.madar-login').getAttribute('dir');
            await language.click();
            await expect(this.page.locator('.madar-login')).toHaveAttribute('dir', before === 'rtl' ? 'ltr' : 'rtl');
            await this.settle();
        } while ((await this.page.locator('.madar-login').getAttribute('dir')) !== (locale === 'ar' ? 'rtl' : 'ltr'));

        await this.page.locator('[id="data.email"]').fill(email);
        await this.page.locator('[id="data.password"]').fill(password);
        await this.page.locator('#form button[type=submit]').click();
        await this.settle();
    }

    async open(url) {
        this.pending = 0;
        const response = await this.page.goto(url.startsWith('http') ? url : `/admin/${url}`);
        expect(response.status(), `${url} must open`).toBe(200);
        await this.settle();
    }

    field(id) {
        return this.page.locator(`[id="${id}"]`);
    }

    async fill(id, value) {
        await this.field(id).fill(String(value));
        await this.field(id).blur();
        await this.settle();
    }

    /** Choose by stored value ("ready") or, when `by` is "text", by what the user reads. */
    async pick(id, value, by = 'value') {
        const native = this.page.locator(`select[id="${id}"]:visible`);
        const choices = this.page.locator('.choices:visible').filter({ has: this.page.locator(`[id="${id}"]`) });
        await native.or(choices).first().waitFor();
        if (await native.count()) {
            await native.selectOption(by === 'value' ? String(value) : { label: value });
            return this.settle();
        }
        const box = choices;
        await box.click();
        const search = box.locator('input.choices__input--cloned:visible');
        if (by === 'text' && (await search.count())) {
            await search.fill(value);
            await this.page.waitForTimeout(1200);
            await this.settle();
        }
        const option = box.locator('.choices__list--dropdown .choices__item--choice');
        await (by === 'value' ? box.locator(`.choices__list--dropdown [data-value="${value}"]`) : option.filter({ hasText: value })).first().click();
        await this.settle();
    }

    async expectPicked(id, value) {
        await expect(this.page.locator(`select[id="${id}"]`)).toHaveValue(value);
    }

    /** Press a page, table or form button by its action name. */
    async action(name, record) {
        const call = record === undefined ? `'${name}'` : `'${name}', '${record}'`;
        await this.page.locator(`[wire\\:click*="Action(${call.replaceAll("'", "\\'")}"]:visible`).first().click();
        await this.settle();
    }

    modal() {
        return this.page.locator('.fi-modal-window:visible').last();
    }

    /** Submit the open dialog, then wait until it closes or the app says why not. */
    async confirm() {
        const dialog = await this.modal().elementHandle();
        await this.modal().locator('button[type=submit]').last().click();
        await expect
            .poll(async () => {
                try {
                    return !(await dialog.isVisible()) || (await this.errors().count()) > 0;
                } catch {
                    return true; // The page moved on to another screen.
                }
            }, { timeout: 120_000 })
            .toBe(true);
        await this.settle();
        await this.expectNoError();
    }

    /** Save a create or edit page. A create page must then move on to the new record. */
    async save() {
        const creating = this.page.url().includes('/create');
        await this.page.locator('main form .fi-form-actions button[type=submit]').first().click();
        if (creating) {
            await Promise.race([
                this.page.waitForURL((url) => !url.pathname.endsWith('/create'), { waitUntil: 'load' }),
                this.errors().first().waitFor().catch(() => {}),
            ]);
        }
        await this.settle();
        await this.expectNoError();
        if (creating) {
            await expect(this.page).not.toHaveURL(/\/create/);
        }
    }

    errors() {
        return this.page.locator('.fi-fo-field-wrp-error-message:visible, .fi-no-notification.fi-status-danger:visible, .fi-no-notification:visible:has(.fi-color-danger)');
    }

    async expectNoError() {
        await this.page.waitForLoadState('load');
        expect((await this.errors().allInnerTexts()).join(' | '), 'the screen shows an error').toBe('');
    }

    recordId() {
        return new URL(this.page.url()).pathname.match(/\/(\d+)(\/|$)/)?.[1];
    }

    async shot(name, options = {}) {
        await this.page.waitForLoadState('load');
        await this.settle();
        await this.page.evaluate(async () => {
            await document.fonts.ready;
            const images = [...document.images].filter((i) => !i.complete).map((i) => new Promise((done) => (i.onload = i.onerror = done)));
            await Promise.race([Promise.all(images), new Promise((done) => setTimeout(done, 8000))]);
        });
        await this.page.waitForTimeout(400);
        const file = path.join(SHOTS, `${name}.png`);
        fs.mkdirSync(path.dirname(file), { recursive: true });
        await this.page.screenshot({ path: file, animations: 'disabled', ...options });
    }
}
