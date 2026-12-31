import { expect, test, type Browser, type Page } from '@playwright/test';

const password = process.env.HRMS_DEMO_PASSWORD ?? '';
async function as(browser: Browser, who: string): Promise<Page> {
    const page = await (await browser.newContext({ permissions: ['geolocation'], geolocation: { latitude: 18.9403, longitude: 72.8357 } })).newPage();
    await page.goto('/login');
    await page.fill('#email', `${who}@example.com`);
    await page.fill('#password', password);
    await page.click('button[type=submit]');
    await page.waitForURL((u) => u.pathname === '/');
    return page;
}

test('wrong password is refused without saying which part was wrong', async ({ page }) => {
    await page.goto('/login');
    await page.fill('#email', 'nobody@example.com');
    await page.fill('#password', 'nope');
    await page.click('button[type=submit]');
    await expect(page.getByRole('alert')).toContainText('do not match');
});

test('each level gets its own dashboard and menu', async ({ browser }) => {
    for (const [who, heading] of [['management', 'Company today'], ['hr', 'HR today'], ['finance', 'Finance today'], ['head', 'Department today'], ['manager', 'Team today'], ['executive', 'Hello, Imran']] as const) {
        const page = await as(browser, who);
        await expect(page.getByRole('heading', { level: 1 })).toHaveText(heading);
        await expect(page.getByRole('button', { name: 'Administration' })).toHaveCount(who === 'executive' ? 0 : 1);
        await page.context().close();
    }
});

test('an employee cannot open payroll', async ({ browser }) => {
    const page = await as(browser, 'executive');
    expect((await page.goto('/payroll'))!.status()).toBe(403);
});

test('leave: apply, manager sees it live, returns it, employee is told', async ({ browser }) => {
    const manager = await as(browser, 'manager');
    await manager.goto('/approvals');
    const before = await manager.locator('article').count();
    const employee = await as(browser, 'executive');
    await employee.goto('/r/leave_requests/create');
    await employee.getByLabel('Leave type').fill('Earned');
    await employee.getByRole('option', { name: /Earned/ }).click();
    const day = new Date(Date.now() + (12 + Math.floor(Math.random() * 65)) * 86400000);
    while (day.getUTCDay() !== 3) day.setUTCDate(day.getUTCDate() + 1);
    const iso = day.toISOString().slice(0, 10);
    await employee.getByLabel('From date').fill(iso);
    await employee.getByLabel('To date').fill(iso);
    await employee.getByLabel('Reason').fill('Browser test');
    await employee.getByRole('button', { name: 'Save' }).click();
    await employee.getByRole('button', { name: 'Send for approval' }).click();
    await expect(employee.getByRole('status').filter({ hasText: 'Submitted' })).toBeVisible();
    await expect(manager.locator('article')).toHaveCount(before + 1, { timeout: 15000 });
    await manager.locator('article').last().getByRole('button', { name: 'Return' }).click();
    await manager.getByLabel(/Reason/).fill('Please choose another day');
    await manager.getByRole('button', { name: 'Return for correction' }).click();
    await expect(manager.locator('article')).toHaveCount(before);
    await employee.goto('/notifications');
    await expect(employee.getByText('Returned for correction').first()).toBeVisible();
});

test('KPI: enter achievement, manager declines, employee sees why', async ({ browser }) => {
    const employee = await as(browser, 'executive');
    await employee.goto('/kpi');
    await employee.getByLabel('Achieved').nth(1).fill(String(3 + Math.floor(Math.random() * 90)));
    await employee.getByRole('button', { name: 'Save for approval' }).click();
    await expect(employee.getByRole('status').filter({ hasText: 'sent for approval' })).toBeVisible();
    const manager = await as(browser, 'manager');
    await manager.goto('/kpi/review');
    await manager.getByRole('link', { name: /Imran Khan/ }).click();
    await manager.locator('tbody tr').last().getByRole('button', { name: 'Decline' }).click();
    await manager.getByLabel('Reason').fill('Attach the visit report');
    await manager.getByRole('button', { name: /^Decline/ }).last().click();
    await expect(manager.getByRole('status').filter({ hasText: 'declined' })).toBeVisible();
    await employee.goto('/kpi');
    await expect(employee.getByText('Attach the visit report').first()).toBeVisible();
});

test('lists filter, and pages fit a phone', async ({ browser }) => {
    const page = await as(browser, 'hr');
    await page.goto('/r/employees');
    await page.getByLabel('Search this list').fill('Imran');
    await expect(page.locator('tbody tr')).toHaveCount(1);
    await page.setViewportSize({ width: 390, height: 844 });
    for (const url of ['/', '/r/employees', '/attendance', '/kpi/team', '/approvals', '/admin/settings']) {
        await page.goto(url);
        expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), url).toBeLessThanOrEqual(0);
    }
});

test('every screen opens without a script error', async ({ browser }) => {
    test.setTimeout(400_000);
    const page = await as(browser, 'admin');
    const problems: string[] = [];
    page.on('pageerror', (e) => problems.push(`${page.url()} ${e.message}`));
    page.on('console', (m) => m.type() === 'error' && problems.push(`${page.url()} ${m.text().slice(0, 160)}`));
    await page.goto('/');
    const nav: { key: string }[] = await page.evaluate(() => JSON.parse(document.querySelector('script[data-page]')!.textContent!).props.nav);
    expect(nav.length).toBeGreaterThan(50);
    const fixed = ['/', '/approvals', '/notifications', '/profile', '/attendance/live', '/attendance/register', '/leave/calendar', '/kpi/team', '/kpi/review', '/kpi/assign', '/incentives', '/payroll', '/org-chart', '/reports', '/admin/setup', '/admin/users', '/admin/roles', '/admin/settings', '/admin/integrations'];
    for (const path of [...fixed, ...nav.map((n) => `/r/${n.key}`)]) {
        const response = await page.goto(path);
        expect(response!.status(), path).toBe(200);
        await expect(page.locator('h1').first(), path).toBeVisible();
    }
    for (const n of nav) {
        const response = await page.goto(`/r/${n.key}/create`);
        // Some records are only created by the system.
        if (response!.status() === 200) await expect(page.locator('h1').first(), n.key).toBeVisible();
        else expect([403, 404], n.key).toContain(response!.status());
    }
    expect(problems.filter((p) => !/status of 40[34]/.test(p))).toEqual([]);
});

test('a form saves every field, even one named like a form property', async ({ browser }) => {
    const page = await as(browser, 'manager');
    await page.goto('/r/tasks/create');
    await page.fill('#f-title', 'Check battery bank');
    await page.fill('#f-progress', '40');
    await page.fill('#f-due_date', '2027-12-31');
    await page.click('button[type=submit]');
    await page.waitForURL(/\/r\/tasks\/\d+/);
    await expect(page.locator('main')).toContainText('40');
    await expect(page.locator('main')).toContainText('31/12/2027');
});
