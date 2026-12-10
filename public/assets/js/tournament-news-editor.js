/**
 * News Editor Media Interaction
 *
 * - ตรวจการเปลี่ยนแปลงของเนื้อหาข่าว
 * - ปิด Media Actions เมื่อยังไม่ได้บันทึก
 * - ยืนยันก่อนนำรูปภาพออก
 */

(() => {
    "use strict";

    const contentForm = document.getElementById("news-content-form");

    const mediaSection = document.querySelector("[data-pr-media-section]");

    if (!contentForm || !mediaSection) {
        return;
    }

    const controls = Array.from(mediaSection.querySelectorAll("[data-pr-media-controls]"));

    if (controls.length === 0) {
        return;
    }

    const dirtyMessage = mediaSection.querySelector("[data-pr-media-dirty-message]");

    const contentFields = ["post_type", "title", "excerpt", "body"];

    // อ่านค่าปัจจุบันของเนื้อหาข่าว

    function getContentState() {
        return JSON.stringify(
            contentFields.map((name) => {
                const field = contentForm.elements.namedItem(name);

                return field ? field.value : "";
            }),
        );
    }

    // เก็บสถานะเมื่อเริ่มเปิดหน้า Editor

    const initialState = getContentState();

    function isDirty() {
        return getContentState() !== initialState;
    }

    // เปิดหรือปิดการจัดการรูปภาพ

    function syncMediaControls() {
        const dirty = isDirty();

        controls.forEach((fieldset) => {
            fieldset.disabled = dirty;
        });

        if (dirtyMessage) {
            dirtyMessage.hidden = !dirty;
        }
    }

    // ตรวจเมื่อแก้ไขเนื้อหา

    contentForm.addEventListener("input", syncMediaControls);

    contentForm.addEventListener("change", syncMediaControls);

    // ตรวจซ้ำก่อนส่ง Media Form

    mediaSection.addEventListener("submit", (event) => {
        const form = event.target;

        if (!(form instanceof HTMLFormElement)) {
            return;
        }

        if (!form.matches("[data-pr-media-form]")) {
            return;
        }

        if (isDirty()) {
            event.preventDefault();

            syncMediaControls();

            return;
        }

        // ยืนยันก่อนนำรูปภาพออก

        if (form.hasAttribute("data-pr-media-remove")) {
            const confirmed = window.confirm("ต้องการนำรูปภาพนี้ออกจากข่าวหรือไม่?");

            if (!confirmed) {
                event.preventDefault();
            }
        }
    });

    // ตรวจสถานะเมื่อกลับมายังหน้าจาก Browser History

    window.addEventListener("pageshow", syncMediaControls);

    // เปิด Media Actions เมื่อเนื้อหาไม่ถูกแก้ไข

    syncMediaControls();
})();
