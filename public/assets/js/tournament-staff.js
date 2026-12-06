"use strict";

/**
 * หน้าที่: ควบคุม Dialog เพิ่มทีมงานและ Confirmation ของคำสั่งเดิม
 * ใช้ Native Dialog เพื่อจัดการ Focus, Escape และป้องกันการคลิกพื้นหลัง
 * ฟอร์มยังส่ง POST และ CSRF ไปยัง Endpoint เดิมตามปกติ
 */
const staffAddDialog = document.querySelector("[data-staff-add-dialog]");

// เปิดฟอร์มเฉพาะเมื่อเพิ่มทีมงาน และปิดกลับสู่รายการโดยไม่ส่งข้อมูล
if (staffAddDialog) {
    document.querySelector("[data-staff-add-open]")?.addEventListener("click", () => {
        staffAddDialog.showModal();
    });
    staffAddDialog.querySelector("[data-staff-add-close]")?.addEventListener("click", () => {
        staffAddDialog.close();
    });

    // ถ้า Backend ส่ง Error จากฟอร์มเพิ่ม ให้แสดงข้อผิดพลาดในบริบทเดิม
    if (staffAddDialog.dataset.openOnLoad === "true") {
        staffAddDialog.showModal();
    }
}

// ==========================================
// Staff Management Dialog
// ==========================================

// เปิดหน้าต่างจัดการสมาชิก
document.querySelectorAll("[data-staff-manage-open]").forEach((button) => {
    button.addEventListener("click", () => {
        const dialogId = button.getAttribute("aria-controls");
        const dialog = document.getElementById(dialogId);

        if (dialog instanceof HTMLDialogElement && !dialog.open) {
            dialog.showModal();
        }
    });
});

// ปิดหน้าต่างจัดการสมาชิก
document.querySelectorAll("[data-staff-manage-dialog]").forEach((dialog) => {
    // ปิดด้วยปุ่มกากบาท
    dialog.querySelector("[data-staff-manage-close]")?.addEventListener("click", () => {
        dialog.close();
    });

    // ปิดเมื่อคลิกภายนอกหน้าต่าง
    dialog.addEventListener("click", (event) => {
        if (event.target !== dialog) {
            return;
        }

        const rect = dialog.getBoundingClientRect();

        const outside =
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom;

        if (outside) {
            dialog.close();
        }
    });
});

// ==========================================
// Shared Dialog Controller
// ==========================================

// เปิดหน้าต่างและสลับระหว่าง Dialog
document.querySelectorAll("[data-dialog-open]").forEach((button) => {
    button.addEventListener("click", () => {
        const targetId = button.getAttribute("aria-controls");
        const target = document.getElementById(targetId);

        if (!(target instanceof HTMLDialogElement) || target.open) {
            return;
        }

        // ปิดหน้าต่างเดิมก่อนเปิดหน้าต่างใหม่
        const current = button.closest("dialog");

        if (current && current.open) {
            current.close();
        }

        target.showModal();
    });
});

// ควบคุมการปิด Shared Dialog
document.querySelectorAll("dialog[data-dialog]").forEach((dialog) => {
    dialog.querySelectorAll("[data-dialog-close]").forEach((button) => {
        button.addEventListener("click", () => {
            dialog.close();
        });
    });

    // ปิดเมื่อคลิกนอกหน้าต่าง
    dialog.addEventListener("click", (event) => {
        if (event.target !== dialog) {
            return;
        }

        const rect = dialog.getBoundingClientRect();

        const outside =
            event.clientX < rect.left ||
            event.clientX > rect.right ||
            event.clientY < rect.top ||
            event.clientY > rect.bottom;

        if (outside) {
            dialog.close();
        }
    });
});

// เปิดหน้าต่างอัตโนมัติเมื่อ Backend ส่งข้อผิดพลาด
const autoDialog = document.querySelector('dialog[data-dialog-open-on-load="true"]');

if (autoDialog instanceof HTMLDialogElement && !autoDialog.open) {
    autoDialog.showModal();
}

// ==========================================
// Shared Confirmation Controller
// ==========================================

const confirmDialog = document.getElementById("shared-confirm-dialog");

const confirmTitle = confirmDialog?.querySelector("#shared-confirm-dialog-heading");

const confirmMessage = confirmDialog?.querySelector("[data-confirm-message]");
const confirmDetail = confirmDialog?.querySelector("[data-confirm-detail]");

const confirmButton = confirmDialog?.querySelector("[data-confirm-submit]");

let pendingAction = null;

// ป้องกันการเรียก Confirmation ซ้ำเมื่อส่งฟอร์ม
const approvedForms = new WeakSet();

// ตรวจสอบคำสั่งก่อนส่งฟอร์ม
document.addEventListener("submit", (event) => {
    const form = event.target;

    if (!(form instanceof HTMLFormElement)) {
        return;
    }

    if (approvedForms.has(form)) {
        approvedForms.delete(form);
        return;
    }

    const message = form.dataset.confirmMessage || form.dataset.staffConfirm;
    const detail = form.dataset.confirmDetail || "";

    if (!message) {
        return;
    }

    // รองรับ View เดิมที่ยังไม่มี Shared Confirmation
    if (!(confirmDialog instanceof HTMLDialogElement) || !confirmTitle || !confirmMessage || !confirmButton) {
        const prompt = [form.dataset.confirmTitle, message, detail].filter(Boolean).join("\n");
        if (!window.confirm(prompt)) {
            event.preventDefault();
        }

        return;
    }

    event.preventDefault();

    if (confirmDialog.open || pendingAction) {
        return;
    }

    const tone = form.dataset.confirmTone || "primary";

    const allowedTones = ["primary", "warning", "danger"];

    const currentDialog = form.closest("dialog");

    // เก็บข้อมูลฟอร์มที่รอการยืนยัน
    pendingAction = {
        form: form,
        submitter: event.submitter,
        previousDialog: currentDialog,
    };

    // กำหนดเนื้อหาตามคำสั่ง
    confirmTitle.textContent = form.dataset.confirmTitle || "ยืนยันการดำเนินการ";

    confirmMessage.textContent = detail && !confirmDetail ? message + " " + detail : message;
    if (confirmDetail) {
        confirmDetail.textContent = detail;
        confirmDetail.hidden = !detail;
    }

    confirmButton.textContent = form.dataset.confirmLabel || "ยืนยัน";

    confirmButton.dataset.tone = allowedTones.includes(tone) ? tone : "primary";

    // ไม่เปิด Dialog ซ้อนกัน
    if (currentDialog && currentDialog.open) {
        currentDialog.close();
    }

    confirmDialog.showModal();
});

// ==========================================
// Confirm Action
// ==========================================

confirmButton?.addEventListener("click", () => {
    if (!pendingAction) {
        return;
    }

    const action = pendingAction;

    pendingAction = null;

    confirmDialog.close();

    if (!action.form.isConnected) {
        return;
    }

    // กลับไปยังหน้าต่างเดิมก่อนส่งฟอร์ม
    // เพื่อให้ Browser แสดง Validation ได้หากข้อมูลไม่ครบ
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
// Cancel Action
// ==========================================

confirmDialog?.addEventListener("close", () => {
    if (!pendingAction) {
        return;
    }

    const action = pendingAction;

    pendingAction = null;

    // เมื่อยกเลิก ให้กลับไปหน้าต่างเดิม
    if (action.previousDialog?.isConnected && !action.previousDialog.open) {
        action.previousDialog.showModal();
    }

    if (action.submitter?.isConnected) {
        action.submitter.focus();
    }
});
