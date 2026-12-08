const assert = require('node:assert/strict');
const path = require('node:path');
const site = process.env.SPORTV3_FIXTURE_URL;
if (!site || !/^http:\/\/127\.0\.0\.1:[0-9]+$/.test(site) || !process.env.SPORTV3_FIXTURE_PASSWORD) {
    console.log('NOT TESTED: set SPORTV3_FIXTURE_URL to the isolated localhost server and SPORTV3_FIXTURE_PASSWORD.');
    process.exit(0);
}
const { chromium } = require(process.env.SPORTV3_PLAYWRIGHT_MODULE || 'playwright');
const url = `${site}/tournament-competitions.php?tournament_id=1&tournament_sport_id=1`;
const img = name => path.join(process.env.SPORTV3_TEST_ARTIFACTS || require("node:os").tmpdir(), `competition-${name}.png`);

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.SPORTV3_CHROME_PATH, headless: true });
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        page.setDefaultTimeout(4500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => {
            if (message.type() === 'error' && !message.location().url.endsWith('/favicon.ico')) errors.push(message.text());
        });
        await page.goto(`${site}/login.php`);
        await page.locator('[name="email"]').fill('admin@fixture.invalid');
        await page.locator('[name="password"]').fill(process.env.SPORTV3_FIXTURE_PASSWORD);
        await Promise.all([page.waitForURL('**/tournaments.php'), page.locator('form button[type=submit]').click()]);
        const response = await page.goto(url);
        assert.equal(response.status(), 200);
        await page.getByRole('heading', { name: 'จัดการการแข่งขัน', exact: true }).waitFor();
        assert.equal(await page.locator('[aria-label="สายการแข่งขัน"]:visible').count() > 0, true);
        assert.match(await page.title(), /จัดการการแข่งขัน/);
        await page.screenshot({ path: img('desktop') });
        console.log('PASS authenticated competition page and saved bracket');

        assert.match(await page.locator('body').innerText(), /Competition fixture/, 'Use only the synthetic fixture server');
        const wizard = page.locator('#competition-wizard');
        const open = async (type, name) => {
            await page.locator('button[aria-controls="stage-create"]:visible').first().click();
            await wizard.locator('[name="name"]').fill(name);
            if (type !== 'LEAGUE') await wizard.locator(`label:has([name="mode"][value="${type}"])`).click();
        };
        const next = () => wizard.locator('[data-wizard-next]').click();
        const back = () => wizard.locator('[data-wizard-back]').click();
        const select = async ids => {
            for (const id of ids) await wizard.locator(`[data-team-option][value="${id}"]`).check();
        };
        const confirm = async () => {
            await next();
            await Promise.all([page.waitForNavigation(), wizard.locator('[data-wizard-save]').click()]);
        };

        const stamp = Date.now();
        await open('LEAGUE', `Browser Manual ${stamp}`);
        await wizard.locator('[data-team-search]').fill('Team 1');
        assert.equal(await wizard.locator('[data-team-row]:visible').count(), 2);
        await wizard.locator('[data-team-search]').clear();
        await select(['1','2','3']);
        await next();
        await wizard.locator('[data-pairing-method]').selectOption('MANUAL');
        await next();
        assert.equal(await wizard.locator('[data-wizard-error]').isVisible(), true);
        await wizard.locator('[data-pair-fill]').click();
        await wizard.locator('[data-pair-list] button').filter({ hasText: 'แก้ไข' }).first().click();
        await wizard.locator('[data-pair-round]').fill('1');
        await wizard.locator('[data-pair-add]').click();
        await next();
        assert.equal(await wizard.locator('[data-match-preview] tr').count(), 3);
        await back();
        assert.equal(await wizard.locator('[data-pair-list] button').filter({ hasText: 'แก้ไข' }).count(), 3);
        await next();
        await confirm();
        await page.getByText(`Browser Manual ${stamp}`, { exact: true }).first().waitFor();
        console.log('PASS search, manual pairing, editing, preview/back, confirm and save');

        await open('KNOCKOUT', `Browser Bracket ${stamp}`);
        await select(['1','2','3','4','5','6']);
        await next();
        await wizard.locator('[data-advanced-draw]').selectOption('RANDOM');
        await wizard.locator('[data-advanced-redraw]').click();
        await wizard.locator('[data-seed-add]').click();
        await wizard.locator('[data-seed-list] select').selectOption('1');
        await wizard.locator('[data-third-place]').check();
        await next();
        await wizard.locator('[data-bracket-preview]').waitFor();
        assert.match(await wizard.locator('[data-bracket-preview]').innerText(), /BYE/);
        assert.match(await wizard.locator('[data-bracket-preview]').innerText(), /ชิงอันดับ 3/);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.screenshot({ path: img('mobile-bracket') });
        await page.setViewportSize({ width: 1440, height: 900 });
        await confirm();
        await page.getByText(`Browser Bracket ${stamp}`, { exact: true }).first().waitFor();
        console.log('PASS knockout random/seed preview, BYE, third place, mobile and save');

        await open('HEATS', `Browser Heats ${stamp}`);
        await select(['1','2','3','4']);
        await next();
        await wizard.locator('[data-heat-count]').fill('2');
        await wizard.locator('[data-heat-size]').fill('3');
        await wizard.locator('[data-advanced-draw]').selectOption('MANUAL');
        await wizard.locator('[data-slot-editor] select').first().selectOption('2');
        await next();
        await wizard.locator('[data-bracket-preview]').waitFor();
        assert.match(await wizard.locator('[data-bracket-preview]').innerText(), /ช่อง/);
        await confirm();
        await page.getByText(`Browser Heats ${stamp}`, { exact: true }).first().waitFor();
        console.log('PASS manual Heat with lanes, preview and save');

        const stage = page.locator('details').filter({ has: page.getByText(`Browser Heats ${stamp}`, { exact: true }) });
        await stage.locator('[data-match-operations]').first().click();
        const operations = page.locator('#match-operations');
        await operations.locator('[name="venue_id"]').selectOption('1');
        await operations.locator('[name="starts_at"]').fill('2030-03-02T09:00');
        await operations.locator('[name="ends_at"]').fill('2030-03-02T10:00');
        await Promise.all([page.waitForNavigation(), operations.getByRole('button', { name: 'บันทึกตาราง', exact: true }).click()]);
        assert.match(await stage.innerText(), /Court A/);
        await stage.locator('[data-match-operations]').first().click();
        await operations.locator('[name="official"]').selectOption('3:REFEREE');
        await Promise.all([page.waitForNavigation(), operations.getByRole('button', { name: 'บันทึกการมอบหมาย', exact: true }).click()]);
        assert.match(await stage.innerText(), /Official/);
        await page.locator('[data-unscheduled-only]').check();
        assert.equal(await stage.locator('[data-competition-match="SCHEDULED"]').isVisible(), false);
        await page.locator('[data-unscheduled-only]').uncheck();
        await stage.locator('[data-match-operations]').first().click();
        await page.screenshot({ path: img('operations') });
        await operations.getByRole('button', { name: 'ยกเลิกตาราง', exact: true }).click();
        await page.locator('#shared-confirm-dialog').waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('#shared-confirm-dialog').isVisible(), false);
        await operations.getByRole('button', { name: 'ปิด', exact: true }).click();
        const action = page.getByRole('button', { name: `จัดการรอบ Browser Bracket ${stamp}` });
        await action.focus();
        await page.keyboard.press('Enter');
        await page.getByRole('dialog', { name: 'จัดการรอบการแข่งขัน' }).getByRole('button', { name: 'จัดรอบฉบับร่างใหม่' }).click();
        assert.equal(await wizard.locator('[name="name"]').inputValue(), `Browser Bracket ${stamp}`);
        await select(['1','2']);
        await next();
        await next();
        await next();
        await wizard.locator('[data-wizard-save]').click();
        assert.equal(await wizard.locator('[data-wizard-error]').isVisible(), true);
        await wizard.locator('[name="confirm_replace"]').check();
        await Promise.all([page.waitForNavigation(), wizard.locator('[data-wizard-save]').click()]);
        assert.equal(await page.locator('details').filter({ has: page.getByText(`Browser Bracket ${stamp}`, { exact: true }) }).locator('[data-competition-match]').count(), 1);
        console.log('PASS schedule, assign official, unscheduled filter, confirmation and keyboard Escape');

        const token = await wizard.locator('[name="csrf_token"]').inputValue();
        const bad = await page.request.post(url, { form: { csrf_token: token, action: 'preview_advanced_plan', mode: 'HEATS', expected_rule_id: '1', plan_json: '{' } });
        assert.equal(bad.status(), 422);
        const official = await browser.newPage();
        await official.goto(`${site}/login.php`);
        await official.locator('[name="email"]').fill('official@fixture.invalid');
        await official.locator('[name="password"]').fill(process.env.SPORTV3_FIXTURE_PASSWORD);
        await Promise.all([official.waitForURL('**/tournaments.php'), official.locator('form button[type=submit]').click()]);
        await official.goto(url);
        await official.getByRole('heading', {name: 'แมตช์ที่ได้รับมอบหมาย', exact: true}).waitFor();
        assert.equal(await official.locator('article').count(), 1);
        assert.match(await official.locator('article').innerText(), new RegExp(`Browser Heats ${stamp}`));
        assert.equal(await official.locator('#competition-wizard').count(), 0);
        console.log('PASS match official sees only the assigned match');
        assert.deepEqual(errors, []);
        console.log('PASS rejects malformed POST and no browser page/console errors');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
