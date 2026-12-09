const assert = require("node:assert/strict");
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
const home = site + "/index.php";
const position = (page, value) => page.locator(`[data-featured-slide][data-position="${value}"]`);

async function assertBannerCrop(image, square = false) {
    const frame = await image.evaluate(async img => {
        await img.decode();
        const style = getComputedStyle(img);
        return { width: parseFloat(style.width), height: parseFloat(style.height), fit: style.objectFit,
            position: style.objectPosition, naturalWidth: img.naturalWidth, naturalHeight: img.naturalHeight };
    });
    assert.ok(Math.abs(frame.width / frame.height - 16 / 9) < 0.02, "Banner frame is 16:9");
    assert.equal(frame.fit, "cover");
    assert.equal(frame.position, "50% 50%");
    if (square) assert.equal(frame.naturalWidth, frame.naturalHeight);
    return frame;
}

async function useRenderedHome(page, count) {
    await page.unroute(home);
    await page.route(home, route => route.fulfill({
        contentType: "text/html; charset=utf-8",
        path: path.join(fixture, `carousel-${count}.html`),
    }));
    await page.goto(home);
    assert.match(await page.title(), /หน้าแรก/);
    assert.equal(await page.locator("[data-featured-slide]").count(), count);
}

(async () => {
    const browser = await chromium.launch({ executablePath: process.env.SPORTV3_CHROME_PATH });
    try {
        const page = await browser.newPage({ viewport: { width: 1440, height: 900 } });
        const errors = [];
        page.on("pageerror", error => errors.push(error.message));
        page.on("console", message => {
            if (message.type() === "error" && message.location().url.startsWith(site)
                && !message.location().url.includes("favicon.ico")) {
                errors.push(message.text());
            }
        });
        await page.route("https://cdnjs.cloudflare.com/**", route => route.fulfill({ contentType: "text/css", body: "" }));
        await page.clock.install();
        await useRenderedHome(page, 0);
        assert.equal(await page.locator(".featured-empty").count(), 1);
        const firstImageURL = "**/public-media.php?kind=banner&id=1";
        await page.route(firstImageURL, route => route.fulfill({
            path: path.join(fixture, "uploads/square.png"),
            contentType: "image/png",
        }));
        await useRenderedHome(page, 1);
        assert.equal(await page.locator("[data-featured-image]").isVisible(), true);
        const singleImage = page.locator("[data-featured-image]");
        const desktopFrame = await assertBannerCrop(singleImage, true);
        assert.equal(desktopFrame.width, 768, "Single banner has a desktop size cap");
        await page.setViewportSize({ width: 1280, height: 720 });
        const shortDesktopFrame = await assertBannerCrop(singleImage, true);
        assert.ok(shortDesktopFrame.height <= 360, "Banner stays within half of a shorter viewport");
        await page.setViewportSize({ width: 1440, height: 900 });
        assert.equal(await page.locator("[data-featured-next]").count(), 0);
        await useRenderedHome(page, 2);
        assert.equal(await position(page, "active").count(), 1);
        assert.equal(await position(page, "next").count(), 1);
        assert.equal(await position(page, "prev").count(), 0);
        await page.emulateMedia({ reducedMotion: "reduce" });
        await useRenderedHome(page, 3);
        assert.equal(await position(page, "prev").count(), 1);
        assert.equal(await position(page, "next").count(), 1);
        assert.equal(await position(page, "prev").evaluate(el => getComputedStyle(el).opacity), "0.35");
        const dots = page.locator("[data-featured-dot]");
        const current = () => page.locator('[data-featured-dot][aria-current="true"]').getAttribute("data-featured-dot");
        assert.equal(await current(), "0");
        await page.emulateMedia({ reducedMotion: "no-preference" });
        await page.locator("[data-featured-playback]").waitFor();
        assert.match(await position(page, "active").evaluate(el => getComputedStyle(el).transitionProperty), /transform.*opacity.*visibility/);
        await page.clock.fastForward(4500);
        assert.equal(await current(), "0");
        await page.clock.fastForward(600);
        assert.equal(await current(), "1");
        await page.locator("[data-featured-next]").click();
        assert.equal(await current(), "2");
        await page.locator("[data-featured-prev]").click();
        assert.equal(await current(), "1");
        await dots.nth(0).click();
        assert.equal(await current(), "0");
        await page.mouse.move(0, 0);
        await page.clock.fastForward(5200);
        assert.equal(await current(), "0", "keyboard focus pauses autoplay");
        await dots.nth(0).evaluate(el => el.blur());
        await position(page, "active").hover();
        await page.clock.fastForward(5200);
        assert.equal(await current(), "0", "hover pauses autoplay");
        const playback = page.locator("[data-featured-playback]");
        await playback.click();
        await playback.evaluate(el => el.blur());
        await page.mouse.move(0, 0);
        await page.clock.fastForward(5200);
        assert.equal(await current(), "0", "pause button persists after blur and mouseout");
        await playback.click();
        await playback.evaluate(el => el.blur());
        await page.mouse.move(0, 0);
        await page.clock.fastForward(5200);
        assert.equal(await current(), "1");
        await page.emulateMedia({ reducedMotion: "reduce" });
        await playback.waitFor({ state: "hidden" });
        await page.clock.fastForward(5200);
        assert.equal(await current(), "1", "reduced motion disables autoplay");
        assert.equal((await assertBannerCrop(position(page, "active").locator("img"))).width, 768);
        await page.screenshot({ path: path.join(fixture, "public-desktop.png") });
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        const mobileFrame = await assertBannerCrop(position(page, "active").locator("img"));
        assert.ok(mobileFrame.width >= 350 && mobileFrame.width <= 390, "Mobile banner fills the content width");
        await page.screenshot({ path: path.join(fixture, "public-mobile.png") });

        const noJs = await browser.newPage({ javaScriptEnabled: false });
        await useRenderedHome(noJs, 3);
        assert.equal(await noJs.locator("[data-featured-slide]:visible").count(), 3);
        assert.equal(await noJs.locator("[data-featured-controls]").isVisible(), false);
        await noJs.close();
        await page.unroute(firstImageURL);
        await page.route(firstImageURL, route => route.fulfill({ status: 200, body: "invalid image" }));
        await useRenderedHome(page, 3);
        await page.locator("[data-featured-image]").first().waitFor({ state: "hidden" });
        assert.equal(await page.locator(".featured-image-fallback").first().isVisible(), true);
        console.log("PASS carousel counts, autoplay, next/previous, dots, pause/play, hover/focus, reduced motion, image error, mobile and no JS");

        await page.setViewportSize({ width: 1440, height: 900 });
        await page.goto(site + "/login.php");
        await page.locator('[name="email"]').fill("cms@fixture.invalid");
        await page.locator('[name="password"]').fill(password);
        await Promise.all([page.waitForURL("**/system-dashboard.php"), page.locator("form button[type=submit]").click()]);
        await page.getByRole("link", { name: "จัดการแบนเนอร์" }).click();
        await page.waitForURL("**/system-banners.php");
        assert.match(await page.title(), /จัดการแบนเนอร์/);
        await page.getByRole("heading", { name: "จัดการแบนเนอร์" }).waitFor();
        await page.screenshot({ path: path.join(fixture, "admin-desktop.png") });
        const add = page.getByRole("button", { name: "เพิ่มแบนเนอร์" });
        await add.click();
        const editor = page.locator("#banner-editor");
        assert.equal(await editor.isVisible(), true);
        await editor.locator('[name="image"]').setInputFiles(path.join(fixture, "uploads/fixture.png"));
        await editor.locator('[data-banner-preview]').waitFor();
        await page.keyboard.press("Escape");
        await editor.waitFor({ state: "hidden" });
        assert.equal(await add.evaluate(el => el === document.activeElement), true);
        await add.click();
        await editor.locator('[name="title"]').fill("Browser fixture");
        await editor.locator('[name="alt_text"]').fill("Browser fixture alt");
        await editor.locator('[name="image"]').setInputFiles(path.join(fixture, "uploads/square.png"));
        await editor.locator('[data-banner-preview]').waitFor();
        await assertBannerCrop(editor.locator("[data-banner-preview]"), true);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await editor.evaluate(el => el.scrollWidth <= el.clientWidth), true);
        await page.setViewportSize({ width: 1440, height: 900 });
        await page.screenshot({ path: path.join(fixture, "admin-dialog.png") });
        const save = editor.getByRole("button", { name: "บันทึกแบนเนอร์" });
        const imageConfirm = page.getByRole("dialog", { name: "ใช้ภาพขนาดนี้ไหม?" });
        await save.click();
        await imageConfirm.waitFor();
        const bounds = await imageConfirm.boundingBox();
        assert.ok(Math.abs(bounds.x + bounds.width / 2 - 720) <= 2);
        assert.ok(Math.abs(bounds.y + bounds.height / 2 - 450) <= 2);
        await page.keyboard.press("Escape");
        await imageConfirm.waitFor({ state: "hidden" });
        assert.equal(await editor.locator('[name="title"]').inputValue(), "Browser fixture");
        assert.equal(await editor.locator('[name="image"]').evaluate(input => input.files[0].name), "square.png");
        assert.equal(await editor.locator('[name="image_acknowledged"]').inputValue(), "0");
        await save.click();
        await imageConfirm.waitFor();
        await page.screenshot({ path: path.join(fixture, "admin-image-confirm.png") });
        await Promise.all([page.waitForNavigation(), imageConfirm.getByRole("button", { name: "ยอมรับและบันทึก" }).click()]);
        const row = page.getByRole("listitem").filter({ hasText: "Browser fixture" });
        assert.match(await row.innerText(), /ปิดเผยแพร่/);
        await row.locator("summary").click();
        await row.getByRole("button", { name: "แก้ไขแบนเนอร์" }).click();
        assert.equal(await editor.locator('[name="title"]').inputValue(), "Browser fixture");
        await editor.locator('[name="image"]').setInputFiles(path.join(fixture, "uploads/fixture.png"));
        await Promise.all([page.waitForNavigation(), save.click()]);
        assert.equal(await imageConfirm.isVisible(), false);
        await row.locator("summary").click();
        await row.getByRole("button", { name: "เปิดเผยแพร่" }).click();
        const confirm = page.locator("#shared-confirm-dialog");
        await confirm.waitFor();
        await Promise.all([page.waitForNavigation(), confirm.getByRole("button", { name: "ยืนยัน", exact: true }).click()]);
        assert.match(await row.innerText(), /เผยแพร่แล้ว/);
        await page.setViewportSize({ width: 390, height: 844 });
        assert.equal(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth), true);
        await page.screenshot({ path: path.join(fixture, "admin-mobile.png") });
        assert.deepEqual(errors, []);
        console.log("PASS admin dashboard navigation, dialog, keyboard focus, preview, upload, editor, confirmation, publication and mobile layout");
    } finally {
        await browser.close();
    }
})().catch(error => {
    console.error(error);
    process.exitCode = 1;
});
