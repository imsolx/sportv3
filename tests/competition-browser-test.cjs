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
        const settingsUrl = sid => `${site}/tournament-sport-settings.php?tournament_id=${sid === 3 ? 2 : 1}&tournament_sport_id=${sid}`;
        const settingsDuration = page.locator('[name="default_match_duration_minutes"]');
        const settingsBreak = page.locator('[name="default_match_break_minutes"]');
        async function saveDefaults(sid, duration, rest) {
            await page.goto(settingsUrl(sid));
            await settingsDuration.fill(duration);
            await settingsBreak.fill(rest);
            await Promise.all([page.waitForNavigation(), page.getByRole('button', { name: 'บันทึกค่าเริ่มต้นการจัดตาราง' }).click()]);
            await page.getByText('บันทึกค่าเริ่มต้นการจัดตารางแล้ว', { exact: true }).waitFor();
            assert.equal(await settingsDuration.inputValue(), duration);
            assert.equal(await settingsBreak.inputValue(), rest);
        }
        await page.goto(settingsUrl(2));
        assert.equal(await settingsDuration.inputValue(), '40');
        assert.equal(await settingsBreak.inputValue(), '7');
        await saveDefaults(1, '30', '5');
        await saveDefaults(3, '55', '12');
        await page.goto(url);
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
        assert.equal(await stage.evaluate(element => element.open), true);
        assert.equal(new URL(page.url()).hash, `#${await stage.getAttribute('id')}`);
        await stage.getByRole('link', { name: 'ไปจัดตาราง' }).click();
        const scheduleUrl = new URL(page.url());
        assert.equal(scheduleUrl.searchParams.get('tab'), 'schedule');
        assert.equal(scheduleUrl.searchParams.get('tournament_sport_id'), '1');
        assert.ok(scheduleUrl.searchParams.get('stage'));
        const schedule = page.getByRole('region', { name: 'ตารางแข่งขัน', exact: true });
        const stats = page.locator('dl[aria-label="ความคืบหน้าของรายการกีฬาที่เลือก"]');
        const metric = async label => Number(await stats.locator('div').filter({
            has: page.getByText(label, { exact: true }),
        }).locator('dd').innerText());
        const scheduledBefore = await metric('จัดตารางแล้ว');
        const staffedBefore = await metric('มีเจ้าหน้าที่');
        await schedule.locator('[data-match-operations]').first().click();
        const operations = page.locator('#match-operations');
        const singleForm = operations.locator('[data-match-schedule-form]');
        async function setScheduleStart(form, date, time) {
            await form.locator('[name="schedule_date"]').fill(date);
            await form.locator('[name="schedule_time"]').fill(time);
        }
        async function saveSingle() {
            await singleForm.getByRole('button', { name: 'ตรวจตาราง', exact: true }).click();
            await singleForm.locator('[data-schedule-review]').waitFor();
            await Promise.all([page.waitForNavigation(), singleForm.locator('[data-schedule-save]').click()]);
        }
        await setScheduleStart(singleForm, '2030-03-02', '09:00');
        assert.equal(await singleForm.locator('[name="duration"]').inputValue(), '30');
        assert.equal(await singleForm.locator('[data-schedule-end]').innerText(), '2030-03-02 09:30');
        await singleForm.locator('[name="duration"]').fill('60');
        assert.equal(await singleForm.locator('[data-schedule-end]').innerText(), '2030-03-02 10:00');
        await operations.getByRole('button', { name: 'เพิ่มสนาม', exact: true }).click();
        const venue = page.locator('#venue-create');
        const singleVenueName = `Browser Single Court ${stamp}`;
        await venue.locator('[name="name"]').fill(singleVenueName);
        await venue.getByRole('button', { name: 'เพิ่มสนาม', exact: true }).click();
        await operations.locator('[name="venue_id"] option:checked').filter({ hasText: singleVenueName }).waitFor({ state: 'attached' });
        assert.equal(await singleForm.locator('[name="schedule_date"]').inputValue(), '2030-03-02');
        assert.equal(await singleForm.locator('[name="schedule_time"]').inputValue(), '09:00');
        assert.equal(await singleForm.locator('[data-schedule-end]').innerText(), '2030-03-02 10:00');
        await operations.locator('[name="venue_id"]').selectOption('1');
        await saveSingle();
        assert.equal(page.url(), scheduleUrl.href);
        assert.match(await schedule.innerText(), /Court A/);
        assert.equal(await metric('จัดตารางแล้ว'), scheduledBefore + 1);
        await schedule.locator('[data-match-operations]').first().click();
        await operations.locator('[name="official"]').selectOption('3:REFEREE');
        await Promise.all([page.waitForNavigation(), operations.getByRole('button', { name: 'บันทึกการมอบหมาย', exact: true }).click()]);
        assert.equal(page.url(), scheduleUrl.href);
        assert.match(await schedule.innerText(), /Official/);
        assert.equal(await metric('มีเจ้าหน้าที่'), staffedBefore + 1);
        await page.screenshot({ path: img('schedule-desktop') });
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.screenshot({ path: img('schedule-mobile') });
        await page.setViewportSize({ width: 1440, height: 900 });
        await schedule.locator('[name="unscheduled"]').check();
        await Promise.all([page.waitForNavigation(), schedule.getByRole('button', { name: 'กรอง', exact: true }).click()]);
        assert.equal(await schedule.locator('[data-competition-match="SCHEDULED"]').count(), 0);
        await page.goto(scheduleUrl.href);
        await schedule.locator('[data-match-operations]').first().click();
        await page.screenshot({ path: img('operations') });
        await operations.getByRole('button', { name: 'ยกเลิกตาราง', exact: true }).click();
        await page.locator('#shared-confirm-dialog').waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await page.locator('#shared-confirm-dialog').isVisible(), false);
        await operations.getByRole('button', { name: 'ปิด', exact: true }).click();
        const tabs = page.getByRole('navigation', { name: 'มุมมองการจัดการแข่งขัน' });
        await tabs.getByRole('link', { name: 'ความพร้อม' }).click();
        assert.equal(new URL(page.url()).searchParams.get('tournament_sport_id'), '1');
        await page.getByRole('heading', { name: 'ความพร้อมของรายการกีฬา' }).waitFor();
        await page.locator('[data-competition-lifecycle]').getByText(/ตรวจ 2 กีฬา/).waitFor();
        await page.screenshot({ path: img('readiness-desktop') });
        await tabs.getByRole('link', { name: 'คู่แข่งขัน' }).click();
        const action = page.getByRole('button', { name: `จัดการรอบ Browser Bracket ${stamp}` });
        const editableStage = page.locator('details').filter({ has: page.getByText(`Browser Bracket ${stamp}`, { exact: true }) });
        const editableStageId = await editableStage.getAttribute('id');
        await action.focus();
        await page.keyboard.press('Enter');
        await page.getByRole('dialog', { name: 'จัดการรอบการแข่งขัน' }).getByRole('button', { name: 'แก้ไขทีมและการจัดคู่' }).click();
        assert.equal(await wizard.locator('[name="name"]').inputValue(), `Browser Bracket ${stamp}`);
        assert.equal(await wizard.locator('[name="mode"]:checked').inputValue(), 'KNOCKOUT');
        assert.equal(await wizard.locator('[data-team-option]:checked').count(), 6);
        for (const id of ['3','4','5','6']) {
            await wizard.locator(`[data-team-option][value="${id}"]`).uncheck();
        }
        await wizard.locator('label:has([name="mode"][value="LEAGUE"])').click();
        await next();
        await next();
        await next();
        assert.match(await wizard.locator('[data-replace-impact]').innerText(), /คู่เดิม .* แมตช์/);
        await page.screenshot({ path: img('stage-replan-impact') });
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.locator('#stage-create').evaluate(element => element.scrollWidth <= element.clientWidth + 1), true);
        await page.screenshot({ path: img('stage-replan-mobile') });
        await page.setViewportSize({ width: 1440, height: 900 });
        await wizard.locator('[data-wizard-save]').click();
        assert.equal(await wizard.locator('[data-wizard-error]').isVisible(), true);
        await wizard.locator('[name="confirm_replace"]').check();
        await Promise.all([page.waitForNavigation(), wizard.locator('[data-wizard-save]').click()]);
        assert.equal(await editableStage.getAttribute('id'), editableStageId);
        assert.equal(await editableStage.locator('[data-competition-match]').count(), 1);
        console.log('PASS schedule, assignment, filters, and draft replan with team/format prefill, confirmation and stable stage');

        await page.goto(url);
        await page.getByRole('button', { name: 'จัดการรอบ Bulk fixture', exact: true }).click();
        const protectedMenu = page.getByRole('dialog', { name: 'จัดการรอบการแข่งขัน' });
        assert.equal(await protectedMenu.getByRole('button', { name: 'แก้ไขทีมและการจัดคู่' }).isEnabled(), false);
        assert.equal(await protectedMenu.getByRole('button', { name: 'ลบรอบการแข่งขัน' }).isEnabled(), false);
        assert.match(await protectedMenu.innerText(), /มีประวัติผลการแข่งขัน.*มีการมอบหมายเจ้าหน้าที่/s);
        assert.match(await protectedMenu.getByRole('link', { name: 'จัดตารางและมอบหมายเจ้าหน้าที่' }).getAttribute('href'), /tab=schedule&stage=/);
        await page.screenshot({ path: img('stage-protected-actions') });
        await page.keyboard.press('Escape');
        const protectedStage = page.locator('details').filter({ has: page.getByText('Bulk fixture', { exact: true }) });
        const scheduledRows = protectedStage.locator('[data-competition-match="SCHEDULED"]');
        assert.equal(await scheduledRows.first().getByRole('button', { name: 'สลับลำดับทีม' }).isEnabled(), false);
        const swapRow = scheduledRows.last();
        const matchId = await swapRow.locator('[name="match_id"]').inputValue();
        const teamsBefore = (await swapRow.getByText(/ VS /).innerText()).split(' VS ');
        await swapRow.getByRole('button', { name: 'สลับลำดับทีม' }).click();
        const confirmSwap = page.locator('#shared-confirm-dialog');
        await Promise.all([page.waitForNavigation(), confirmSwap.getByRole('button', { name: 'สลับลำดับทีม' }).click()]);
        assert.equal(await swapRow.locator('[name="match_id"]').inputValue(), matchId);
        assert.equal(await swapRow.getByText(/ VS /).innerText(), teamsBefore.reverse().join(' VS '));
        console.log('PASS protected stage explains locks, result freezes its pair and eligible scheduled pair swaps in place');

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

        await open('HEATS', `Browser Bulk ${stamp}`);
        await select(['1','2','3','4']);
        await next();
        await wizard.locator('[data-heat-count]').fill('2');
        await wizard.locator('[data-heat-size]').fill('2');
        await next();
        await wizard.locator('[data-bracket-preview]').waitFor();
        await confirm();
        const bulkStage = page.locator('details').filter({ has: page.getByText(`Browser Bulk ${stamp}`, { exact: true }) });
        await bulkStage.getByRole('link', { name: 'ไปจัดตาราง' }).click();
        const bulkUrl = page.url();
        const bulk = page.locator('#match-batch');
        await schedule.locator('[data-batch-all]').check();
        await schedule.getByRole('button', { name: 'จัดตารางหลายแมตช์' }).click();
        const bulkDate = bulk.locator('[name="schedule_date"]');
        assert.equal(await bulkDate.getAttribute('min'), '2030-03-01');
        assert.equal(await bulkDate.getAttribute('max'), '2030-03-02');
        assert.equal(await bulk.locator('[name="duration"]').inputValue(), '30');
        assert.equal(await bulk.locator('[name="break"]').inputValue(), '5');
        await setScheduleStart(bulk, '2030-03-01', '23:30');
        await bulk.locator('[name="venue_id"]').selectOption('1');
        await bulk.getByRole('button', { name: 'ตรวจตัวอย่าง' }).click();
        await bulk.getByText('ทุกแมตช์ผ่านการตรวจ พร้อมยืนยัน').waitFor();
        assert.match(await bulk.locator('[data-batch-results]').innerText(), /2030-03-02 00:05 ถึง 2030-03-02 00:35/);
        await setScheduleStart(bulk, '2030-03-02', '23:30');
        await bulk.getByRole('button', { name: 'ตรวจตัวอย่าง' }).click();
        await bulk.getByText(/วันแข่งขันอยู่นอกช่วงทัวร์นาเมนท์/).first().waitFor();
        assert.equal(await bulk.getByRole('button', { name: 'ยืนยันและบันทึก' }).isEnabled(), false);
        await bulkDate.fill('2030-03-03');
        assert.match(await bulkDate.evaluate(field => field.validationMessage), /ไม่เกิน 2030-03-02/);
        await setScheduleStart(bulk, '2030-03-02', '08:30');
        await bulk.locator('[name="venue_id"]').selectOption('1');
        await bulk.getByRole('button', { name: 'ตรวจตัวอย่าง' }).click();
        await bulk.getByText('สนามถูกใช้ในช่วงเวลานี้แล้ว').waitFor();
        assert.equal(await bulk.getByRole('button', { name: 'ยืนยันและบันทึก' }).isEnabled(), false);
        assert.equal(await schedule.locator('[data-competition-match="SCHEDULED"]').count(), 0);

        await setScheduleStart(bulk, '2030-03-02', '16:30');
        await bulk.locator('[name="break"]').fill('10');
        await bulk.getByRole('button', { name: 'เพิ่มสนาม', exact: true }).click();
        const venueName = `Browser Court ${stamp}`;
        await venue.locator('[name="name"]').fill(venueName);
        await venue.getByRole('button', { name: 'เพิ่มสนาม', exact: true }).click();
        await bulk.locator('[name="venue_id"] option:checked').filter({ hasText: venueName }).waitFor({ state: 'attached' });
        assert.equal(await bulkDate.inputValue(), '2030-03-02');
        assert.equal(await bulk.locator('[name="schedule_time"]').inputValue(), '16:30');
        assert.equal(await bulk.locator('[name="break"]').inputValue(), '10');
        await bulk.getByRole('button', { name: 'ตรวจตัวอย่าง' }).click();
        await bulk.getByText('ทุกแมตช์ผ่านการตรวจ พร้อมยืนยัน').waitFor();
        assert.match(await bulk.locator('[data-batch-results]').innerText(), /17:10 ถึง 2030-03-02 17:40/);
        await page.screenshot({ path: img('batch-preview-desktop') });
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await bulk.evaluate(element => element.scrollWidth <= element.clientWidth + 1), true);
        await page.screenshot({ path: img('batch-preview-mobile') });
        await page.setViewportSize({ width: 1440, height: 900 });
        await Promise.all([page.waitForNavigation(), bulk.getByRole('button', { name: 'ยืนยันและบันทึก' }).click()]);
        assert.equal(page.url(), bulkUrl);
        assert.equal(await schedule.locator('[data-competition-match="SCHEDULED"]').count(), 2);
        assert.equal(await schedule.getByText(venueName, { exact: true }).count(), 2);

        await schedule.locator('[data-batch-all]').check();
        await schedule.getByRole('button', { name: 'มอบหมายหลายแมตช์' }).click();
        await bulk.locator('[name="official"]').selectOption('5:SCORER');
        await bulk.getByRole('button', { name: 'ตรวจตัวอย่าง' }).click();
        await bulk.getByText('ทุกแมตช์ผ่านการตรวจ พร้อมยืนยัน').waitFor();
        await Promise.all([page.waitForNavigation(), bulk.getByRole('button', { name: 'ยืนยันและบันทึก' }).click()]);
        assert.equal(page.url(), bulkUrl);
        assert.equal(await schedule.getByText('Backup', { exact: true }).count(), 2);
        const noReview = await page.request.post(bulkUrl, { form: {
            csrf_token: token, action: 'save_match_batch', batch_json: '{}',
        } });
        assert.equal(noReview.status(), 409);
        console.log('PASS bulk schedule preview conflict, venue preserves input, schedule and assign a full stage, reject save without review');

        const lifecycleBase = `${site}/tournament-competitions.php?tournament_id=2&tournament_sport_id=3`;
        const readinessUrl = `${lifecycleBase}&tab=readiness`;
        const lifecycleScheduleUrl = `${lifecycleBase}&tab=schedule`;
        await page.goto(lifecycleBase);
        assert.match(await page.locator('body').innerText(), /Competition lifecycle fixture/, 'Use only the synthetic lifecycle fixture');
        await page.getByRole('link', { name: 'ตรวจความพร้อมก่อนเผยแพร่' }).click();
        const lifecycle = page.locator('[data-competition-lifecycle]');
        await lifecycle.getByText('ข้อมูลการแข่งขันยังไม่พร้อม', { exact: true }).waitFor();
        assert.equal(await lifecycle.getByRole('button', { name: 'เผยแพร่ทัวร์นาเมนท์' }).count(), 0);
        const statusPost = { csrf_token: token, action: 'transition_competition', target_status: 'PUBLISHED', status_revision: '1' };
        const missingCsrf = await page.request.post(readinessUrl, { form: { ...statusPost, csrf_token: 'invalid' } });
        assert.equal(missingCsrf.status(), 403);
        const blocked = await page.request.post(readinessUrl, { form: statusPost });
        assert.equal(blocked.status(), 409);

        const manager = await browser.newPage();
        await manager.goto(`${site}/login.php`);
        await manager.locator('[name="email"]').fill('manager@fixture.invalid');
        await manager.locator('[name="password"]').fill(process.env.SPORTV3_FIXTURE_PASSWORD);
        await Promise.all([manager.waitForURL('**/tournaments.php'), manager.locator('form button[type=submit]').click()]);
        await manager.goto(readinessUrl);
        assert.equal(await manager.locator('[data-competition-lifecycle]').count(), 0);
        const managerToken = await manager.locator('#competition-wizard [name="csrf_token"]').inputValue();
        const unauthorized = await manager.request.post(readinessUrl, { form: { ...statusPost, csrf_token: managerToken } });
        assert.equal(unauthorized.status(), 403);
        await manager.close();
        console.log('PASS lifecycle rejects blocked transitions, invalid CSRF and sport manager writes');

        const scheduleCheck = lifecycle.locator('[data-lifecycle-check="schedule"]');
        await scheduleCheck.locator('summary').click();
        const scheduleFix = scheduleCheck.getByRole('link', { name: 'ไปจัดตาราง', exact: true }).first();
        assert.match(await scheduleFix.getAttribute('href'), /tournament_sport_id=3&tab=schedule#competition-schedule-match-\d+$/);
        await page.screenshot({ path: img('lifecycle-blocked') });
        await scheduleFix.click();
        await schedule.locator('[data-match-operations]').click();
        const scheduleDate = singleForm.locator('[name="schedule_date"]');
        const scheduleTime = singleForm.locator('[name="schedule_time"]');
        const singleDuration = singleForm.locator('[name="duration"]');
        const calculatedEnd = singleForm.locator('[data-schedule-end]');
        assert.equal(await scheduleDate.getAttribute('min'), '2030-04-01');
        assert.equal(await scheduleDate.getAttribute('max'), '2030-04-02');
        assert.ok(['2030-04-01', '2030-04-02'].includes(await scheduleDate.inputValue()));
        assert.equal(await singleDuration.inputValue(), '55');
        assert.match(await operations.locator('#match-schedule-window').innerText(), /2030-04-01 ถึง 2030-04-02.*Asia\/Bangkok/s);
        assert.match(await operations.getByRole('link', { name: 'แก้ไขช่วงวันที่โครงการ' }).getAttribute('href'), /tournament_id=2&edit=1$/);
        await page.screenshot({ path: img('schedule-date-range') });
        await setScheduleStart(singleForm, '2030-04-01', '23:30');
        await singleDuration.fill('120');
        assert.equal(await calculatedEnd.innerText(), '2030-04-02 01:30');
        await scheduleDate.fill('2030-03-31');
        assert.match(await scheduleDate.evaluate(field => field.validationMessage), /ตั้งแต่ 2030-04-01/);
        await setScheduleStart(singleForm, '2030-04-01', '09:00');
        await singleDuration.fill('60');
        await operations.locator('[name="venue_id"]').selectOption({ label: 'Fixture lifecycle court' });
        const scheduleData = JSON.parse(await schedule.locator('[data-match-operations]').getAttribute('data-match-operations'));
        const courtId = await operations.locator('[name="venue_id"]').inputValue();
        const proposed = {
            match_id: scheduleData.id, expected_version: scheduleData.version, schedule_date: '2030-04-01',
            schedule_time: '09:00', duration: '60', venue_id: courtId, ends_at: '2030-04-01T17:00',
        };
        const outside = await page.request.post(lifecycleScheduleUrl, { form: {
            csrf_token: token, action: 'preview_match_schedule',
            schedule_json: JSON.stringify({ ...proposed, schedule_date: '2030-04-03' }),
        } });
        assert.equal(outside.status(), 422);
        assert.match(await outside.text(), /เลือกไม่เกิน 2030-04-02/);
        const previewPost = { csrf_token: token, action: 'preview_match_schedule', schedule_json: JSON.stringify(proposed) };
        const previewResponse = await page.request.post(lifecycleScheduleUrl, { form: previewPost });
        assert.equal(previewResponse.status(), 200);
        const previewBody = await previewResponse.json();
        assert.match(previewBody.schedule.after.end, /T10:00:/);
        const noSingleReview = await page.request.post(lifecycleScheduleUrl, {
            form: { ...previewPost, action: 'save_match_schedule', preview_token: 'invalid' },
        });
        assert.equal(noSingleReview.status(), 409);
        await saveSingle();
        const staleSchedule = await page.request.post(lifecycleScheduleUrl, { form: previewPost });
        assert.equal(staleSchedule.status(), 409);
        await schedule.locator('[data-match-operations]').click();
        assert.equal(await singleDuration.inputValue(), '60');
        await scheduleTime.fill('09:30');
        assert.equal(await calculatedEnd.innerText(), '2030-04-01 10:30');
        await singleForm.getByRole('button', { name: 'ตรวจตาราง', exact: true }).click();
        await singleForm.locator('[data-schedule-review]').waitFor();
        assert.match(await singleForm.locator('[data-schedule-before]').innerText(), /09:00 ถึง 2030-04-01 10:00/);
        assert.match(await singleForm.locator('[data-schedule-after]').innerText(), /09:30 ถึง 2030-04-01 10:30/);
        await page.screenshot({ path: img('reschedule-preview') });
        await Promise.all([page.waitForNavigation(), singleForm.getByRole('button', { name: 'ยืนยันเลื่อนการแข่งขัน' }).click()]);
        await schedule.locator('[data-match-operations]').click();
        await operations.locator('[name="official"]').selectOption('8:REFEREE');
        await Promise.all([page.waitForNavigation(), operations.getByRole('button', { name: 'บันทึกการมอบหมาย', exact: true }).click()]);
        const matchData = JSON.parse(await schedule.locator('[data-match-operations]').getAttribute('data-match-operations'));
        await page.goto(readinessUrl);
        await lifecycle.getByText('ข้อมูลการแข่งขันพร้อมแล้ว', { exact: true }).waitFor();
        assert.equal(await lifecycle.locator('[name="status_revision"]').inputValue(), '1');

        const removed = await page.request.post(lifecycleScheduleUrl, { maxRedirects: 0, form: {
            csrf_token: token, action: 'remove_official', match_id: matchData.id, expected_version: matchData.version,
            old_official: '8:REFEREE',
        } });
        assert.equal(removed.status(), 303);
        const changedAfterInspection = await page.request.post(readinessUrl, { form: statusPost });
        assert.equal(changedAfterInspection.status(), 409);
        assert.match(await changedAfterInspection.text(), /ยังไม่มีเจ้าหน้าที่บันทึกผลที่มีสิทธิ์/);
        await page.goto(lifecycleScheduleUrl);
        await schedule.locator('[data-match-operations]').click();
        await operations.locator('[name="official"]').selectOption('8:REFEREE');
        await Promise.all([page.waitForNavigation(), operations.getByRole('button', { name: 'บันทึกการมอบหมาย', exact: true }).click()]);
        await page.goto(readinessUrl);

        assert.equal(await page.getByRole('region', { name: 'ทดสอบมุมมองตามบทบาท' }).count(), 0);
        const retiredEndpoint = await page.request.post(site + '/role-preview.php', { maxRedirects: 0 });
        assert.equal(retiredEndpoint.status(), 404);

        const confirmation = page.locator('#shared-confirm-dialog');
        await lifecycle.getByRole('button', { name: 'เผยแพร่ทัวร์นาเมนท์' }).click();
        assert.match(await confirmation.innerText(), /ไม่รองรับการย้อนกลับเป็นฉบับร่าง/);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.screenshot({ path: img('lifecycle-publish-mobile') });
        await page.setViewportSize({ width: 1440, height: 900 });
        await Promise.all([page.waitForNavigation(), confirmation.getByRole('button', { name: 'เผยแพร่ทัวร์นาเมนท์' }).click()]);
        assert.equal(page.url(), readinessUrl);
        await lifecycle.getByRole('heading', { name: 'ความพร้อมก่อนเริ่มการแข่งขัน' }).waitFor();
        assert.equal(await lifecycle.locator('[name="status_revision"]').inputValue(), '2');
        assert.equal(await page.locator('#competition-wizard').count(), 0);
        await official.goto(lifecycleBase);
        await official.getByRole('link', { name: 'บันทึกผลการแข่งขัน' }).click();
        const scoreUrl = official.url();
        assert.equal(await official.getByRole('button', { name: 'บันทึกร่าง', exact: true }).count(), 0);
        const stale = await page.request.post(readinessUrl, { form: { ...statusPost, target_status: 'ONGOING' } });
        assert.equal(stale.status(), 409);
        assert.match(await stale.text(), /สถานะทัวร์นาเมนท์มีการเปลี่ยนแปลง/);
        const afterPublish = await page.request.post(lifecycleScheduleUrl, { form: previewPost });
        assert.equal(afterPublish.status(), 409);
        assert.match(await afterPublish.text(), /ไม่สามารถจัดเตรียมการแข่งขันในสถานะปัจจุบัน/);
        await lifecycle.getByRole('button', { name: 'เริ่มการแข่งขัน', exact: true }).click();
        await Promise.all([page.waitForNavigation(), confirmation.getByRole('button', { name: 'เริ่มการแข่งขัน' }).click()]);
        assert.equal(page.url(), readinessUrl);
        await page.getByRole('heading', { name: 'เริ่มการแข่งขันแล้ว', exact: true }).waitFor();
        console.log('PASS lifecycle links, readiness recheck, retired role switch, publish, stale revision and start competition');

        await official.goto(lifecycleBase);
        await official.getByRole('link', { name: 'บันทึกผลการแข่งขัน' }).click();
        assert.equal(official.url(), scoreUrl);
        const scoreForm = official.locator('form:has(button[value="save_draft"])');
        const scores = scoreForm.locator('input[name^="scores["]');
        const fields = await scores.evaluateAll(inputs => inputs.map(input => input.name));
        assert.equal(fields.length, 2);
        assert.ok(fields.every(name => /^scores\[\d+\]$/.test(name)));
        await scores.nth(0).fill('abc');
        await scores.nth(1).fill('1');
        const note = 'ผลทดสอบจากบัญชีผู้บันทึก';
        await scoreForm.locator('[name="note"]').fill(note);
        const invalidScore = await Promise.all([
            official.waitForNavigation(), scoreForm.getByRole('button', { name: 'บันทึกร่าง' }).click(),
        ]);
        assert.equal(invalidScore[0].status(), 422);
        assert.equal(await scores.nth(0).inputValue(), 'abc');
        assert.equal(await scoreForm.locator('[name="note"]').inputValue(), note);
        await scores.nth(0).fill('3');
        const initialDraft = await scoreForm.evaluate(form => Object.fromEntries(new FormData(form)));
        await Promise.all([official.waitForNavigation(), scoreForm.getByRole('button', { name: 'บันทึกร่าง' }).click()]);
        await official.getByText('บันทึกร่างผลการแข่งขันสำเร็จ', { exact: true }).waitFor();
        assert.equal(Number(await scores.nth(0).inputValue()), 3);
        assert.equal(Number(await scores.nth(1).inputValue()), 1);
        assert.equal(await scoreForm.locator('[name="note"]').inputValue(), note);
        const draftId = await scoreForm.locator('[name="result_id"]').inputValue();
        assert.ok(Number(draftId) > 0);
        const staleDraft = await official.request.post(scoreUrl, { form: { ...initialDraft, action: 'save_draft' } });
        assert.equal(staleDraft.status(), 409);
        await official.screenshot({ path: img('result-draft') });

        const unassigned = await browser.newPage();
        await unassigned.goto(`${site}/login.php`);
        await unassigned.locator('[name="email"]').fill('backup@fixture.invalid');
        await unassigned.locator('[name="password"]').fill(process.env.SPORTV3_FIXTURE_PASSWORD);
        await Promise.all([unassigned.waitForURL('**/tournaments.php'), unassigned.locator('form button[type=submit]').click()]);
        const assignedOnly = await unassigned.goto(scoreUrl);
        assert.ok([403, 404].includes(assignedOnly.status()));
        await unassigned.close();

        await scores.nth(0).fill('4');
        const submitSnapshot = await scoreForm.evaluate(form => Object.fromEntries(new FormData(form)));
        assert.equal(submitSnapshot.result_id, draftId);
        await Promise.all([official.waitForNavigation(), scoreForm.getByRole('button', { name: 'ส่งตรวจสอบ', exact: true }).click()]);
        await official.getByText('ส่งผลการแข่งขันเพื่อตรวจสอบสำเร็จ', { exact: true }).waitFor();
        assert.equal(await official.getByRole('button', { name: 'บันทึกร่าง', exact: true }).count(), 0);
        assert.equal(await official.getByRole('button', { name: 'ส่งตรวจสอบ', exact: true }).count(), 0);
        await official.getByText('รอตรวจสอบ', { exact: true }).first().waitFor();
        const repeatSubmit = await official.request.post(scoreUrl, { form: { ...submitSnapshot, action: 'submit' } });
        assert.equal(repeatSubmit.status(), 409);
        await official.screenshot({ path: img('result-submitted') });
        console.log('PASS date bounds, batch crossing project end, assigned score entry, validation, stale result revision, draft and submit');

        const reviewUrl = `${site}/tournament-result-reviews.php?tournament_id=2&result_id=${draftId}&page=1`;
        await page.goto(reviewUrl);
        const correction = page.locator('#result-score-correction-form');
        await page.getByText('แก้คะแนนและอนุมัติ', { exact: true }).click();
        const correctedScores = correction.locator('input[name^="scores["]');
        assert.deepEqual(await correctedScores.evaluateAll(inputs => inputs.map(input => input.value)), ['4', '1']);
        await correctedScores.nth(0).fill('0');
        await correction.locator('textarea[name="comment"]').fill('แก้คะแนนตามใบบันทึกการแข่งขัน');
        const correctionInput = await correction.evaluate(form => Object.fromEntries(new FormData(form)));
        const scorerReview = await official.request.post(reviewUrl, {
            form: { ...correctionInput, csrf_token: submitSnapshot.csrf_token },
        });
        assert.equal(scorerReview.status(), 403);
        const invalidCorrection = await page.request.post(reviewUrl, {
            form: { ...correctionInput, [fields[0]]: 'invalid' },
        });
        assert.equal(invalidCorrection.status(), 422);
        await page.screenshot({ path: img('result-correction-form') });
        await Promise.all([
            page.waitForNavigation(),
            correction.getByRole('button', { name: 'บันทึกคะแนนและอนุมัติ', exact: true }).click(),
        ]);
        await page.getByText('แก้คะแนนและอนุมัติผลการแข่งขันสำเร็จ', { exact: true }).waitFor();
        assert.notEqual(new URL(page.url()).searchParams.get('result_id'), draftId);
        await page.getByText('ผู้แก้คะแนน', { exact: true }).waitFor();
        await page.getByText('อนุมัติแล้ว', { exact: true }).first().waitFor();
        const staleCorrection = await page.request.post(reviewUrl, { form: correctionInput });
        assert.equal(staleCorrection.status(), 409);
        await official.reload();
        await official.getByText('อนุมัติแล้ว', { exact: true }).first().waitFor();
        await page.screenshot({ path: img('result-correction-approved') });
        console.log('PASS project admin corrects and approves independently, scorer denied, original revision retained');

        const approvedUrl = page.url();
        await page.getByText('แก้คะแนนฉุกเฉิน', { exact: true }).click();
        assert.deepEqual(await correctedScores.evaluateAll(inputs => inputs.map(input => input.value)), ['0', '1']);
        await correctedScores.nth(0).fill('3');
        await correction.locator('textarea[name="comment"]').fill('ตรวจพบคะแนนผิดหลังอนุมัติ');
        const emergencyInput = await correction.evaluate(form => Object.fromEntries(new FormData(form)));
        const missingReason = await page.request.post(approvedUrl, { form: { ...emergencyInput, comment: '' } });
        assert.equal(missingReason.status(), 422);
        const scorerEmergency = await official.request.post(approvedUrl, {
            form: { ...emergencyInput, csrf_token: submitSnapshot.csrf_token },
        });
        assert.equal(scorerEmergency.status(), 403);
        await page.screenshot({ path: img('emergency-correction-form') });
        await Promise.all([
            page.waitForNavigation(),
            correction.getByRole('button', { name: 'อนุมัติผลฉบับแก้ไขฉุกเฉิน', exact: true }).click(),
        ]);
        await page.getByText('อนุมัติผลฉบับแก้ไขฉุกเฉินสำเร็จ', { exact: true }).waitFor();
        const emergencyUrl = page.url();
        assert.notEqual(emergencyUrl, approvedUrl);
        await page.getByRole('link', { name: 'ดูผลก่อนแก้คะแนน' }).click();
        assert.equal(page.url(), approvedUrl);
        assert.equal(await page.getByText('แก้คะแนนฉุกเฉิน', { exact: true }).count(), 0);
        await page.getByRole('link', { name: 'ดูผลฉบับที่ใช้แทน' }).click();
        assert.equal(page.url(), emergencyUrl);
        const staleEmergency = await page.request.post(approvedUrl, { form: emergencyInput });
        assert.equal(staleEmergency.status(), 409);
        console.log('PASS emergency correction replaces an approved score and links both revisions');

        assert.deepEqual(errors, []);
        console.log('PASS rejects malformed POST and no browser page/console errors');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
