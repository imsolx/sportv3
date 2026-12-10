"use strict";

/**
 * หน้าที่: ควบคุมเมนูจัดการข่าว
 *
 * - จัดตำแหน่ง Floating Menu
 * - ป้องกันเมนูล้นขอบหน้าจอ
 * - คืน Focus หลังปิด Confirmation
 * - ใช้ Shared Dialog Controller เดิม
 */

(() => {
    const menus = Array.from(document.querySelectorAll("[data-news-action-menu]"));

    const confirmDialog = document.getElementById("shared-confirm-dialog");

    // ไม่เปิด Action หากไม่มี Confirmation Component
    // หรือ Browser ไม่รองรับ Popover API

    if (
        menus.length === 0 ||
        !(confirmDialog instanceof HTMLDialogElement) ||
        typeof HTMLElement.prototype.showPopover !== "function"
    ) {
        return;
    }

    let lastTrigger = null;
    let scheduleTrigger = null;

    const scheduleDialog = document.getElementById("news-schedule-dialog");
    const scheduleHeading = document.getElementById("news-schedule-dialog-heading");
    const scheduleForm = document.getElementById("news-schedule-form");
    const publicationTime = scheduleForm?.querySelector("input[name='publish_at_local']");
    const scheduledPostId = scheduleForm?.querySelector("input[name='post_id']");
    const scheduledPostVersion = scheduleForm?.querySelector("input[name='expected_updated_at']");
    const scheduledPostTitle = scheduleForm?.querySelector("[data-schedule-post-title]");
    const scheduleSubmit = scheduleForm?.querySelector("[data-schedule-submit]");
    const defaultScheduleHeading = scheduleHeading?.textContent ?? "";

    const scheduleReady =
        scheduleDialog instanceof HTMLDialogElement &&
        scheduleHeading instanceof HTMLElement &&
        scheduleForm instanceof HTMLFormElement &&
        publicationTime instanceof HTMLInputElement &&
        scheduledPostId instanceof HTMLInputElement &&
        scheduledPostVersion instanceof HTMLInputElement &&
        scheduledPostTitle instanceof HTMLElement &&
        scheduleSubmit instanceof HTMLButtonElement;

    function updateScheduleSubmit() {
        scheduleSubmit.disabled =
            !scheduledPostId.value || !scheduledPostVersion.value || !publicationTime.validity.valid;
    }

    if (scheduleReady) {
        const defaultScheduleAction = scheduleForm.action;

        publicationTime.addEventListener("input", updateScheduleSubmit);
        window.addEventListener("pageshow", updateScheduleSubmit);
        scheduleForm.addEventListener("submit", (event) => {
            if (scheduleSubmit.disabled || !scheduleForm.reportValidity()) {
                event.preventDefault();
                return;
            }

            scheduleSubmit.disabled = true;
        });
        scheduleDialog.addEventListener("close", () => {
            scheduleForm.reset();
            scheduleForm.action = defaultScheduleAction;
            scheduledPostId.value = "";
            scheduledPostVersion.value = "";
            scheduleHeading.textContent = defaultScheduleHeading;
            scheduledPostTitle.textContent = "";
            updateScheduleSubmit();

            queueMicrotask(() => {
                if (scheduleTrigger?.isConnected && !scheduleDialog.open) {
                    scheduleTrigger.focus({ preventScroll: true });
                }

                scheduleTrigger = null;
            });
        });
    }

    // ==========================================
    // 1. Menu Position
    // ==========================================

    function positionMenu(menu, trigger) {
        const rect = trigger.getBoundingClientRect();

        const width = menu.offsetWidth || 208;

        const height = menu.offsetHeight || 180;

        const gap = 6;

        const margin = 8;

        let left = rect.right - width;

        let top = rect.bottom + gap;

        // ป้องกันเมนูล้นด้านซ้ายและขวา

        left = Math.max(
            margin,

            Math.min(left, window.innerWidth - width - margin),
        );

        // เปิดขึ้นด้านบนเมื่อพื้นที่ด้านล่างไม่พอ

        if (top + height > window.innerHeight - margin) {
            top = rect.top - height - gap;
        }

        top = Math.max(margin, top);

        menu.style.left = `${left}px`;

        menu.style.top = `${top}px`;
    }

    // ==========================================
    // 2. Initialize Menus
    // ==========================================

    menus.forEach((menu) => {
        const trigger = document.getElementById(`${menu.id}-trigger`);

        if (!trigger) {
            return;
        }

        menu.hidden = false;

        trigger.disabled = false;

        menu.querySelectorAll("[data-news-publication-button]").forEach((button) => {
            button.disabled = false;
        });

        if (scheduleReady) {
            menu.querySelectorAll("[data-news-schedule-open]").forEach((button) => {
                const { publicationUrl, postId, postVersion, postTitle, publishAt } = button.dataset;
                if (!publicationUrl || !postId || !postVersion) {
                    return;
                }

                button.disabled = false;
                button.addEventListener("click", () => {
                    scheduleTrigger = trigger;
                    scheduleForm.action = publicationUrl;
                    scheduledPostId.value = postId;
                    scheduledPostVersion.value = postVersion;
                    scheduledPostTitle.textContent = postTitle ?? "";
                    publicationTime.value = publishAt ?? "";
                    scheduleHeading.textContent = publishAt
                        ? "เปลี่ยนเวลาเผยแพร่"
                        : defaultScheduleHeading;
                    updateScheduleSubmit();
                });
            });
        }

        // เตรียมตำแหน่งก่อนเปิดเมนู

        menu.addEventListener("beforetoggle", (event) => {
            if (event.newState === "open") {
                positionMenu(menu, trigger);
            }
        });

        // คำนวณขนาดจริงหลังเปิดเมนู

        menu.addEventListener("toggle", (event) => {
            const isOpen = event.newState === "open";

            trigger.setAttribute("aria-expanded", String(isOpen));

            if (isOpen) {
                positionMenu(menu, trigger);
            }
        });

        // เก็บ Trigger สำหรับคืน Focus

        menu.addEventListener(
            "submit",
            (event) => {
                if (event.target instanceof HTMLFormElement && event.target.matches("[data-news-publication-form]")) {
                    lastTrigger = trigger;
                }
            },
            true,
        );
    });

    // ==========================================
    // 3. Close Floating Menus
    // ==========================================

    function closeMenus() {
        menus.forEach((menu) => {
            if (menu.matches(":popover-open")) {
                menu.hidePopover();
            }
        });
    }

    // ปิดเมนูเมื่อเปลี่ยนขนาดหน้าต่าง

    window.addEventListener("resize", closeMenus);

    // ปิดเมนูเมื่อเลื่อนตารางหรือหน้าเว็บ
    // แต่ยังเลื่อนภายในเมนูได้

    document.addEventListener(
        "scroll",
        (event) => {
            const target = event.target;

            if (target instanceof Element && target.closest("[data-news-action-menu]")) {
                return;
            }

            closeMenus();
        },
        true,
    );

    // ==========================================
    // 4. Restore Focus
    // ==========================================

    confirmDialog.addEventListener("close", () => {
        queueMicrotask(() => {
            if (lastTrigger?.isConnected && !confirmDialog.open) {
                lastTrigger.focus({
                    preventScroll: true,
                });
            }

            lastTrigger = null;
        });
    });
})();
