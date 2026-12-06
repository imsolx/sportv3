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
// Staff Action Confirmation
// ==========================================

// ยืนยันก่อนส่งคำสั่งไปยัง Backend
document.addEventListener("submit", (event) => {
    if (!(event.target instanceof HTMLFormElement)) {
        return;
    }

    const message = event.target.dataset.staffConfirm;

    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});
