import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './e2e',
    outputDir: './test-results',
    // Real mail, storage and PDF calls make some steps slow.
    timeout: 900_000,
    expect: { timeout: 20_000 },
    // The language is saved on the user, so tests must not run side by side.
    workers: 1,
    reporter: [['list'], ['html', { open: 'never' }]],
    use: {
        baseURL: process.env.E2E_URL ?? 'http://real-estate-system.test',
        channel: 'chrome',
        headless: !process.env.E2E_HEADED,
        viewport: { width: 1440, height: 900 },
        deviceScaleFactor: 1.5,
        actionTimeout: 20_000,
        navigationTimeout: 60_000,
        trace: { mode: 'retain-on-failure', screenshots: false },
        screenshot: 'only-on-failure',
    },
});
