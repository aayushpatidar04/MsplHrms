import { defineConfig } from '@playwright/test';

// Needs a running installation seeded with DemoSeeder: see docs/TEST_REPORT.md
export default defineConfig({
    testDir: 'tests/e2e',
    workers: 1,
    retries: 0,
    timeout: 45_000,
    use: { baseURL: process.env.E2E_URL ?? 'http://127.0.0.1:8000', permissions: ['geolocation'], geolocation: { latitude: 18.9403, longitude: 72.8357 }, launchOptions: { executablePath: process.env.CHROME_PATH || undefined, args: ['--no-sandbox'] } },
});
