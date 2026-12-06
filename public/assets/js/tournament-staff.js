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

// คงการยืนยันก่อนเปลี่ยนบทบาท ระงับ หรือเปิดใช้งานสมาชิก
document.addEventListener("submit", (event) => {
    const message = event.target.dataset.staffConfirm;
    if (message && !window.confirm(message)) {
        event.preventDefault();
    }
});
