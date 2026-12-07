/**
 * Single Participation Matrix
 *
 * หนึ่งทีมต่อหนึ่งรายการแข่งขัน
 * เลือกหลายรายการก่อนบันทึกพร้อมกัน
 */

(() => {
    "use strict";

    const form = document.querySelector("#team-matrix-form");

    if (!form) return;

    const find = (selector) => form.querySelector(selector);

    const cells = [...form.querySelectorAll("[data-matrix-cell]")];

    const columns = [...form.querySelectorAll("[data-column-select]")];

    const rows = [...form.querySelectorAll("[data-matrix-row]")];

    const search = document.querySelector("#matrix-search");

    const payload = find("[data-matrix-payload]");
    const countInput = find("[data-matrix-count]");
    const totalLabel = find("[data-matrix-total]");
    const saveButton = find("[data-save-matrix]");
    const clearButton = find("[data-clear-matrix]");
    const errorBox = find("[data-matrix-error]");

    const MAX = 200;

    let submitting = false;

    const selected = () => cells.filter((cell) => cell.checked);

    function showError(message = "") {
        if (!errorBox) return;

        errorBox.textContent = message;
        errorBox.hidden = message === "";
    }

    // อ่านเฉพาะช่องที่เพิ่มทีมได้และอยู่ในผลค้นหา
    function columnCells(eventId) {
        return cells.filter((cell) => cell.dataset.event === eventId && !cell.closest("[data-matrix-row]").hidden);
    }

    // ==========================================
    // 1. อัปเดตสถานะ
    // ==========================================

    function render() {
        const count = selected().length;

        cells.forEach((cell) => {
            cell.disabled = submitting || (!cell.checked && count >= MAX);
        });

        columns.forEach((column) => {
            const group = columnCells(column.dataset.columnSelect);

            const checked = group.filter((cell) => cell.checked).length;

            column.checked = group.length > 0 && checked === group.length;

            column.indeterminate = checked > 0 && checked < group.length;

            column.disabled = submitting || group.length === 0;
        });

        if (totalLabel) {
            totalLabel.textContent = `เลือกเพิ่ม ${count} รายการ`;
        }

        if (saveButton) {
            saveButton.disabled = submitting || count === 0 || count > MAX;

            saveButton.textContent = submitting
                ? "กำลังบันทึก..."
                : count > 0
                  ? `บันทึก ${count} รายการ`
                  : "บันทึกการจัดทีม";
        }

        if (clearButton) {
            clearButton.disabled = submitting || count === 0;
        }
    }

    // ==========================================
    // 2. เลือกทีมรายช่อง
    // ==========================================

    cells.forEach((cell) => {
        cell.addEventListener("change", () => {
            showError();

            if (selected().length > MAX) {
                cell.checked = false;

                showError("เพิ่มได้สูงสุด 200 รายการต่อครั้ง");
            }

            render();
        });
    });

    // ==========================================
    // 3. เลือกทุกทีมในคอลัมน์
    // ==========================================

    columns.forEach((column) => {
        column.addEventListener("change", () => {
            showError();

            const group = columnCells(column.dataset.columnSelect);

            const additional = group.filter((cell) => !cell.checked).length;

            if (column.checked && selected().length + additional > MAX) {
                showError("จำนวนรายการเกิน 200 กรุณาแบ่งบันทึก");

                render();

                return;
            }

            group.forEach((cell) => {
                cell.checked = column.checked;
            });

            render();
        });
    });

    // ==========================================
    // 4. ค้นหาทีม
    // ==========================================

    search?.addEventListener("input", () => {
        const keyword = search.value.trim().toLocaleLowerCase("th");

        rows.forEach((row) => {
            const name = row.dataset.search.toLocaleLowerCase("th");

            row.hidden = !name.includes(keyword);
        });

        render();
    });

    // ==========================================
    // 5. ล้างรายการที่ยังไม่ได้บันทึก
    // ==========================================

    clearButton?.addEventListener("click", () => {
        cells.forEach((cell) => {
            cell.checked = false;
        });

        showError();

        render();
    });

    // ==========================================
    // 6. ส่งรายการเข้า Backend
    // ==========================================

    form.addEventListener("submit", (event) => {
        if (submitting) {
            event.preventDefault();

            return;
        }

        const entries = selected().map((cell) => ({
            tournament_sport_id: cell.dataset.event,

            team_id: cell.dataset.team,
        }));

        if (entries.length < 1 || entries.length > MAX) {
            event.preventDefault();

            showError("กรุณาเลือกรายการที่ต้องการเพิ่ม");

            return;
        }

        payload.value = JSON.stringify(entries);

        countInput.value = String(entries.length);

        submitting = true;

        render();
    });

    // ==========================================
    // 7. ป้องกันข้อมูลสูญหายก่อนบันทึก
    // ==========================================

    window.addEventListener("beforeunload", (event) => {
        if (!submitting && selected().length > 0) {
            event.preventDefault();

            event.returnValue = "";
        }
    });

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    render();
})();
