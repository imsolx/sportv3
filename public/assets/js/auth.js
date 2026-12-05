/*
 * หน้าที่: ควบคุมการโต้ตอบของหน้า Authentication
 * การทำงาน: แสดงและซ่อนรหัสผ่าน พร้อมเปลี่ยนไอคอน
 * และข้อความ Accessibility ตามสถานะปัจจุบัน
 */

"use strict";

// ค้นหาปุ่มแสดงและซ่อนรหัสผ่านทั้งหมด
const passwordToggles = document.querySelectorAll("[data-password-toggle]");

passwordToggles.forEach((button) => {
    // ค้นหา Input และ Icon ที่สัมพันธ์กับปุ่ม
    const inputId = button.getAttribute("aria-controls");
    const input = document.getElementById(inputId);
    const icon = button.querySelector("i");

    // ตรวจสอบองค์ประกอบก่อนเริ่มทำงาน
    if (!(input instanceof HTMLInputElement) || input.type !== "password" || !icon) {
        return;
    }

    // เปิดใช้งานปุ่มเมื่อ JavaScript พร้อมทำงาน
    button.hidden = false;

    button.addEventListener("click", () => {
        const showPassword = input.type === "password";

        // สลับประเภท Input
        input.type = showPassword ? "text" : "password";

        // สลับไอคอน Font Awesome
        icon.classList.toggle("fa-eye", !showPassword);
        icon.classList.toggle("fa-eye-slash", showPassword);

        // ปรับข้อความสำหรับผู้ใช้และ Screen Reader
        const label = showPassword ? "ซ่อนรหัสผ่าน" : "แสดงรหัสผ่าน";

        button.setAttribute("aria-label", label);
        button.setAttribute("title", label);
    });
});
