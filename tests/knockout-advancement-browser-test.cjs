const assert = require('node:assert/strict');
const path = require('node:path');

const site = process.env.SPORTV3_FIXTURE_URL;
const fixturePassword = process.env.SPORTV3_FIXTURE_PASSWORD;
const finalId = process.env.SPORTV3_KNOCKOUT_FINAL;
if (!/^http:\/\/127\.0\.0\.1:\d+$/.test(site ?? '') || !fixturePassword || !/^\d+$/.test(finalId ?? '')) {
    console.log('NOT TESTED: set SPORTV3_FIXTURE_URL, SPORTV3_FIXTURE_PASSWORD and SPORTV3_KNOCKOUT_FINAL.');
    process.exit(0);
}

const { chromium } = require(process.env.SPORTV3_PLAYWRIGHT_MODULE || 'playwright');
const artifactDirectory = process.env.SPORTV3_TEST_ARTIFACTS || require('node:os').tmpdir();
const bracketUrl = site + '/tournament-competitions.php?tournament_id=3&tournament_sport_id=4';
const resultUrl = site + '/tournament-results.php?tournament_id=3&tournament_sport_id=4&match_id=' + finalId;

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.SPORTV3_CHROME_PATH });
    const errors = [];
    const login = async (email) => {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        page.on('pageerror', error => errors.push(error.message));
        page.on('console', message => {
            if (message.type() === 'error' && !message.location().url.endsWith('/favicon.ico')) {
                errors.push(message.text());
            }
        });
        await page.route('https://cdnjs.cloudflare.com/**', route => route.fulfill({ contentType: 'text/css', body: '' }));
        await page.goto(site + '/login.php');
        await page.locator('[name=email]').fill(email);
        await page.locator('[name=password]').fill(fixturePassword);
        await Promise.all([page.waitForURL('**/tournaments.php'), page.locator('form button[type=submit]').click()]);
        return page;
    };

    try {
        const admin = await login('admin@fixture.invalid');
        assert.equal((await admin.goto(bracketUrl)).status(), 200);
        await admin.getByText('Knockout advancement fixture', { exact: true }).first().waitFor();
        const final = admin.locator('#bracket-match-' + finalId);
        assert.match(await final.innerText(), /\bA\b[\s\S]*\bB\b/);
        assert.match(await final.innerText(), /ยังไม่มีผล/);
        assert.match(await admin.locator('body').innerText(), /ได้ BYE: A/);
        assert.equal(await final.locator('a[href^="#bracket-match-"]').count(), 1);
        console.log('PASS browser shows the persisted final, source link and BYE');

        const official = await login('official@fixture.invalid');
        assert.equal((await official.goto(resultUrl)).status(), 200);
        assert.match(await official.title(), /บันทึกผลการแข่งขัน/);
        const scoreForm = official.locator('#score-entry-form');
        const scores = scoreForm.locator('input[name^="scores["]');
        assert.equal(await scores.count(), 2);
        await scores.nth(0).fill('2.5');
        await scores.nth(1).fill('1.5');
        await Promise.all([
            official.waitForNavigation(),
            scoreForm.getByRole('button', { name: 'บันทึกร่าง', exact: true }).click(),
        ]);
        const resultId = await scoreForm.locator('[name=result_id]').inputValue();
        await Promise.all([
            official.waitForNavigation(),
            scoreForm.getByRole('button', { name: 'ส่งตรวจสอบ', exact: true }).click(),
        ]);
        await official.getByText('ส่งผลการแข่งขันเพื่อตรวจสอบสำเร็จ', { exact: true }).waitFor();
        const reviewUrl = site + '/tournament-result-reviews.php?tournament_id=3&result_id=' + resultId;
        assert.equal((await official.request.get(reviewUrl)).status(), 403);
        assert.equal((await admin.goto(reviewUrl)).status(), 200);
        const reviewForm = admin.locator('#result-review-form');
        await reviewForm.locator('[name=decision][value=APPROVE]').check();
        const approval = await reviewForm.evaluate(form => Object.fromEntries(new FormData(form)));
        const invalidCsrf = await admin.request.post(reviewUrl, { form: { ...approval, csrf_token: 'invalid' } });
        assert.equal(invalidCsrf.status(), 403);
        await Promise.all([
            admin.waitForNavigation(),
            reviewForm.getByRole('button', { name: 'ยืนยันคำตัดสิน', exact: true }).click(),
        ]);
        await admin.getByText('อนุมัติผลการแข่งขันสำเร็จ', { exact: true }).waitFor();
        assert.equal(await admin.getByText('แก้คะแนนฉุกเฉิน', { exact: true }).count(), 0);
        console.log('PASS browser score draft, submission, role check, CSRF and final approval');

        await admin.goto(bracketUrl);
        assert.match(await final.innerText(), /อนุมัติแล้ว[\s\S]*2\.5[\s\S]*ชนะ[\s\S]*1\.5[\s\S]*แพ้/);
        await final.scrollIntoViewIfNeeded();
        await admin.screenshot({ path: path.join(artifactDirectory, 'knockout-approved-bracket.png') });
        await admin.setViewportSize({ width: 390, height: 844 });
        assert.equal(await admin.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await admin.screenshot({ path: path.join(artifactDirectory, 'knockout-mobile-bracket.png') });
        assert.deepEqual(errors, []);
        console.log('PASS browser reload shows official score and outcome on desktop and mobile');
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
