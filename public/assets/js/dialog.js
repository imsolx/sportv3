"use strict";

/**
 * หน้าที่: Shared Dialog Controller
 * ควบคุม Native Dialog และ Confirmation ร่วมกันทั้งระบบ
 *
 * - เปิด ปิด และสลับหน้าต่าง
 * - ควบคุม Backdrop และ Focus
 * - ยืนยันคำสั่งก่อนส่งฟอร์ม
 * - รักษา Validation และ POST เดิม
 */

(() => {
    let rootTrigger = null;
    let pendingAction = null;

    const approvedForms = new WeakSet();

    const allowedTones = ["primary", "warning", "danger"];

    // ==========================================
    // 1. Dialog Utilities
    // ==========================================

    function restoreFocus() {
        if (pendingAction || document.querySelector("dialog[open]")) {
            return;
        }

        if (rootTrigger?.isConnected) {
            rootTrigger.focus({
                preventScroll: true,
            });
        }

        rootTrigger = null;
    }

    function isOutsideDialog(dialog, event) {
        const rect = dialog.getBoundingClientRect();

        return (
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom
        );
    }

    function openDialog(target, trigger = null) {
        if (!(target instanceof HTMLDialogElement) || target.open) {
            return;
        }

        const current = document.querySelector("dialog[data-dialog][open]");

        if (!current && trigger) {
            rootTrigger = trigger;
        }

        if (current) {
            current.close();
        }

        target.showModal();
    }

    // ==========================================
    // 2. Open Dialog
    // ==========================================

    document.addEventListener("click", (event) => {
        if (!(event.target instanceof Element)) {
            return;
        }

        const trigger = event.target.closest("[data-dialog-open]");

        if (trigger) {
            const target = document.getElementById(trigger.getAttribute("aria-controls") || "");

            if (target?.matches("dialog[data-dialog]")) {
                openDialog(target, trigger);
            }

            return;
        }

        const closeButton = event.target.closest("[data-dialog-close]");

        if (closeButton) {
            const dialog = closeButton.closest("dialog[data-dialog]");

            if (dialog?.open) {
                dialog.close();
            }
        }
    });

    // ==========================================
    // 3. Backdrop & Focus
    // ==========================================

    document.querySelectorAll("dialog[data-dialog]").forEach((dialog) => {
        let pressedOutside = false;

        dialog.addEventListener("pointerdown", (event) => {
            pressedOutside =
                dialog.dataset.dialogBackdropClose === "true" &&
                event.target === dialog &&
                isOutsideDialog(dialog, event);
        });

        dialog.addEventListener("pointercancel", () => {
            pressedOutside = false;
        });

        dialog.addEventListener("click", (event) => {
            const shouldClose = pressedOutside && event.target === dialog && isOutsideDialog(dialog, event);

            pressedOutside = false;

            if (shouldClose) {
                dialog.close();
            }
        });

        dialog.addEventListener("close", () => {
            pressedOutside = false;

            queueMicrotask(restoreFocus);
        });
    });

    // ==========================================
    // 4. Shared Confirmation Elements
    // ==========================================

    const confirmDialog = document.getElementById("shared-confirm-dialog");

    const confirmTitle = confirmDialog?.querySelector("#shared-confirm-dialog-heading");

    const confirmMessage = confirmDialog?.querySelector("[data-confirm-message]");

    const confirmDetail = confirmDialog?.querySelector("[data-confirm-detail]");

    const confirmButton = confirmDialog?.querySelector("[data-confirm-submit]");

    // ==========================================
    // 5. Request Confirmation
    // ==========================================

    document.addEventListener("submit", (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (approvedForms.has(form)) {
            approvedForms.delete(form);
            return;
        }

        const message = form.dataset.confirmMessage;
        const detail = form.dataset.confirmDetail || "";

        if (!message) {
            return;
        }

        // ป้องกันการส่งคำสั่งโดยไม่ได้รับการยืนยัน
        event.preventDefault();

        if (!(confirmDialog instanceof HTMLDialogElement) || !confirmTitle || !confirmMessage || !confirmButton) {
            console.error("Shared Confirmation Component is missing.");

            return;
        }

        if (confirmDialog.open || pendingAction) {
            return;
        }

        const tone = form.dataset.confirmTone || "primary";
        const previousDialog = form.closest("dialog[open]");

        pendingAction = {
            form,
            submitter: event.submitter,
            previousDialog,
        };

        if (!previousDialog) {
            rootTrigger = event.submitter || document.activeElement;
        }

        confirmTitle.textContent = form.dataset.confirmTitle || "ยืนยันการดำเนินการ";

        confirmMessage.textContent = detail && !confirmDetail ? `${message} ${detail}` : message;

        if (confirmDetail) {
            confirmDetail.textContent = detail;
            confirmDetail.hidden = !detail;
        }

        // เชื่อมข้อความอธิบายกับ Dialog สำหรับ Screen Reader
        const descriptionIds = [confirmMessage.id];

        if (detail && confirmDetail?.id) {
            descriptionIds.push(confirmDetail.id);
        }

        confirmDialog.setAttribute("aria-describedby", descriptionIds.join(" "));

        confirmButton.textContent = form.dataset.confirmLabel || "ยืนยัน";

        confirmButton.dataset.tone = allowedTones.includes(tone) ? tone : "primary";

        openDialog(confirmDialog);
    });

    // ==========================================
    // 6. Confirm Action
    // ==========================================

    confirmButton?.addEventListener("click", () => {
        if (!pendingAction || !confirmDialog.open) {
            return;
        }

        const action = pendingAction;

        pendingAction = null;

        confirmDialog.close();

        if (!action.form.isConnected) {
            return;
        }

        if (action.previousDialog?.isConnected && !action.previousDialog.open) {
            action.previousDialog.showModal();
        }

        approvedForms.add(action.form);

        try {
            if (action.submitter instanceof HTMLElement && action.submitter.form === action.form) {
                action.form.requestSubmit(action.submitter);
            } else {
                action.form.requestSubmit();
            }
        } finally {
            approvedForms.delete(action.form);
        }
    });

    // ==========================================
    // 7. Cancel Confirmation
    // ==========================================

    confirmDialog?.addEventListener("close", () => {
        if (confirmDialog.open || !pendingAction) {
            return;
        }

        const action = pendingAction;

        pendingAction = null;

        if (action.previousDialog?.isConnected && !action.previousDialog.open) {
            action.previousDialog.showModal();
        }

        if (action.submitter?.isConnected) {
            action.submitter.focus({
                preventScroll: true,
            });
        }
    });

    // ==========================================
    // 8. Automatic Dialog
    // ==========================================

    const autoDialog = document.querySelector('dialog[data-dialog-open-on-load="true"]');

    if (autoDialog instanceof HTMLDialogElement) {
        const trigger =
            Array.from(document.querySelectorAll("[data-dialog-open]")).find(
                (button) => button.getAttribute("aria-controls") === autoDialog.id,
            ) ?? null;

        openDialog(autoDialog, trigger);
    }
})();
