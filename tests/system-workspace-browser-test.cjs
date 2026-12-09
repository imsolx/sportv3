const assert = require("node:assert/strict");
const { execFileSync } = require("node:child_process");
const fs = require("node:fs");
const path = require("node:path");

const fixture = process.env.SPORTV3_CMS_FIXTURE;
const site = process.env.SPORTV3_CMS_URL;
if (!fixture || !/^http:\/\/127\.0\.0\.1:[0-9]+$/.test(site || "")) {
    console.log("SKIP Set SPORTV3_CMS_FIXTURE and SPORTV3_CMS_URL to the isolated deployment.");
    process.exit(0);
}
const { password } = JSON.parse(fs.readFileSync(path.join(fixture, "fixture.json")));
const { chromium } = require(process.env.SPORTV3_PLAYWRIGHT_MODULE || "playwright");

function fixtureSql(sql) {
    return execFileSync(process.env.SPORTV3_PHP_PATH || "php", ["-r", `
        $settings = json_decode(file_get_contents($argv[1] . '/fixture.json'), true, 512, JSON_THROW_ON_ERROR);
        $pdo = require $argv[1] . '/config/database.php';
        if (!preg_match('/^sportv3_cms_fixture_[a-f0-9]{10}$/D', $settings['schema'])
            || $pdo->query('SELECT DATABASE()')->fetchColumn() !== $settings['schema']) {
            throw new RuntimeException('Expected a synthetic CMS database.');
        }
        $pdo->exec("SET time_zone = '+00:00'");
        $pdo->exec($argv[2]);
    `, fixture, sql], { encoding: "utf8" });
}

function setPermission(code, granted) {
    assert.ok(["system.cms.manage", "system.audit.read", "system.users.manage", "system.settings.manage"].includes(code));
    fixtureSql(granted
        ? `INSERT IGNORE INTO role_permissions VALUES ('SYSTEM_ADMIN','${code}','SYSTEM')`
        : `DELETE FROM role_permissions WHERE role_code='SYSTEM_ADMIN' AND permission_code='${code}'`);
}

async function login(page, email, redirect) {
    await page.goto(site + "/login.php");
    await page.locator('[name="email"]').fill(email);
    await page.locator('[name="password"]').fill(password);
    await Promise.all([
        page.waitForURL("**/" + redirect),
        page.locator("form button[type=submit]").click(),
    ]);
}

(async () => {
    // Run after the CMS HTTP suite. It seeds two users, nine published banners and a soft-deleted tournament.
    fixtureSql(`
        INSERT IGNORE INTO permissions VALUES ('system.users.manage','SYSTEM','Users'),
            ('system.settings.manage','SYSTEM','Settings');
        UPDATE sports SET is_active=0 WHERE code='CHESS';
        INSERT INTO audit_logs (actor_user_id, tournament_id, action_code, entity_table, before_json)
            VALUES (2,1,'fixture.tournament.activity','tournaments','{"private":"do not render"}');
    `);
    setPermission("system.users.manage", true);
    setPermission("system.settings.manage", true);
    const browser = await chromium.launch({ executablePath: process.env.SPORTV3_CHROME_PATH });
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 }, reducedMotion: "reduce" });
        const failures = [];
        page.on("pageerror", error => failures.push(error.message));
        page.on("response", response => {
            if (response.url().startsWith(site) && response.status() >= 400
                && response.request().resourceType() !== "document"
                && !response.url().endsWith("/favicon.ico")) failures.push(response.url());
        });
        for (const route of ["system-dashboard.php", "system-banners.php", "system-banner-preview.php?id=1"]) {
            const response = await page.request.get(site + "/" + route, { maxRedirects: 0 });
            assert.equal(response.status(), 302);
            assert.match(response.headers().location, /login\.php$/);
        }
        const staff = await browser.newPage();
        await login(staff, "staff@fixture.invalid", "tournaments.php");
        for (const route of ["system-dashboard.php", "system-banners.php", "system-banner-preview.php?id=1"]) {
            assert.equal((await staff.request.get(site + "/" + route)).status(), 403);
        }

        await login(page, "cms@fixture.invalid", "system-dashboard.php");
        const dashboard = site + "/system-dashboard.php";
        const nav = page.getByRole("navigation", { name: "เมนูระบบส่วนกลาง" });
        assert.equal((await page.goto(dashboard)).status(), 200);
        await page.getByRole("heading", { name: "ภาพรวมระบบ" }).waitFor();
        assert.equal(await page.evaluate(async () =>
            (await document.fonts.load('900 16px "System Workspace Icons"', "\uf0db")).length), 1);
        assert.match(await page.title(), /ภาพรวมระบบ/);
        assert.equal(await nav.locator('[aria-current="page"]').innerText(), "ภาพรวมระบบ");
        assert.equal(await nav.locator('[aria-disabled="true"]:not([href])').count(), 4);
        assert.equal(await nav.locator('a[href*="tournament_id"]').count(), 0);
        const counts = Object.fromEntries(await page.locator("[data-system-count]").evaluateAll(nodes =>
            nodes.map(node => [node.dataset.systemCount, Number(node.textContent.trim().replaceAll(",", ""))])));
        assert.deepEqual(counts, { users: 2, tournaments: 0, sports: 13, banners: 9 });
        const activity = page.locator("#recent-activity");
        assert.match(await activity.innerText(), /เพิ่มแบนเนอร์/);
        assert.doesNotMatch(await activity.innerText(), /fixture\.tournament\.activity|do not render/);
        assert.match(await activity.locator("time").first().getAttribute("datetime"), /\+07:00$/);
        const quickAccess = page.getByRole("link", { name: "จัดการแบนเนอร์", exact: true });
        assert.equal(await quickAccess.count(), 1);
        console.log("PASS dashboard, login redirect, permissions, real fixture counts and system audit scope");

        const desktopToggle = page.locator("[data-sidebar-toggle]");
        const aside = page.locator("#dashboard-sidebar");
        await desktopToggle.click();
        assert.equal(await aside.getAttribute("data-collapsed"), "true");
        await page.reload();
        await aside.locator('a[aria-current="page"]').waitFor();
        assert.equal(await desktopToggle.getAttribute("aria-expanded"), "false");
        assert.equal(await page.evaluate(() => localStorage.getItem("sportv3.dashboard.sidebar.collapsed")), null);
        await desktopToggle.click();
        assert.equal(await aside.getAttribute("data-collapsed"), "false");
        await page.screenshot({ path: path.join(fixture, "system-workspace-desktop.png") });

        await page.setViewportSize({ width: 390, height: 844 });
        const mobileToggle = page.getByRole("button", { name: "เปิดเมนูระบบส่วนกลาง" });
        assert.equal(await aside.isVisible(), false);
        await mobileToggle.click();
        const drawer = page.getByRole("dialog", { name: "เมนูระบบส่วนกลาง" });
        await drawer.waitFor();
        assert.equal(await page.locator("#main-content").evaluate(el => el.inert), true);
        assert.equal(await page.evaluate(() => document.activeElement.matches("[data-mobile-sidebar-close]")), true);
        await page.keyboard.press("Shift+Tab");
        assert.equal(await page.evaluate(() => document.activeElement.getAttribute("href")), "system-banners.php");
        await page.keyboard.press("Tab");
        assert.equal(await page.evaluate(() => document.activeElement.matches("[data-mobile-sidebar-close]")), true);
        await page.screenshot({ path: path.join(fixture, "system-workspace-mobile.png") });
        await page.keyboard.press("Escape");
        await drawer.waitFor({ state: "hidden" });
        assert.equal(await mobileToggle.evaluate(el => el === document.activeElement), true);
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await mobileToggle.click();
        await drawer.getByRole("link", { name: "จัดการเว็บไซต์" }).click();
        await page.waitForURL("**/system-banners.php");
        await page.getByRole("heading", { name: "จัดการแบนเนอร์", exact: true }).waitFor();
        await mobileToggle.click();
        assert.equal(await drawer.locator('[aria-current="page"]').innerText(), "จัดการเว็บไซต์");
        await page.keyboard.press("Escape");
        await page.setViewportSize({ width: 1440, height: 900 });
        console.log("PASS sidebar desktop persistence, mobile focus trap, Escape, navigation and active menu");

        setPermission("system.audit.read", false);
        assert.equal((await page.goto(dashboard)).status(), 200);
        assert.equal(await activity.count(), 0);
        assert.equal(await nav.getByText("ประวัติการดำเนินงาน").count(), 0);
        setPermission("system.audit.read", true);
        setPermission("system.cms.manage", false);
        await page.reload();
        assert.equal(await quickAccess.count(), 0);
        assert.equal(await nav.getByText("จัดการเว็บไซต์").count(), 0);
        assert.equal((await page.request.get(site + "/system-banners.php")).status(), 403);
        assert.equal((await page.request.get(site + "/system-banner-preview.php?id=1")).status(), 403);
        setPermission("system.audit.read", false);
        setPermission("system.users.manage", false);
        setPermission("system.settings.manage", false);
        assert.equal((await page.request.get(dashboard)).status(), 403);
        console.log("PASS permission revocation independently controls navigation, workspace, CMS and audit");

        const publicPage = await staff.request.get(site + "/index.php");
        assert.equal(publicPage.status(), 200);
        const html = await publicPage.text();
        assert.doesNotMatch(html, /href="(?:login|system-dashboard|system-banners)\.php/);
        assert.match(html, /data-featured-carousel/);
        assert.deepEqual(failures, []);
        await staff.close();
        console.log("PASS public homepage regression and first-party browser health");
    } finally {
        for (const code of ["system.cms.manage", "system.audit.read", "system.users.manage", "system.settings.manage"]) {
            setPermission(code, true);
        }
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
