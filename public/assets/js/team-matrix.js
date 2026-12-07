/**
 * Simplified Team Assignment Matrix
 *
 * - หนึ่งปุ่มต่อช่อง
 * - เลือกจำนวนทีมผ่าน Dialog
 * - เก็บรายการใหม่ก่อนบันทึก
 * - ไม่แก้ไขหรือลบทีมที่มีอยู่แล้ว
 */

(() => {
    "use strict";

    const form = document.querySelector("#team-matrix-form");

    if (!form) return;

    const cells = Array.from(form.querySelectorAll("[data-matrix-cell]"));

    const columns = Array.from(form.querySelectorAll("[data-column-select]"));

    const rows = Array.from(form.querySelectorAll("[data-matrix-row]"));

    const search = document.querySelector("#matrix-search");

    const dialog = document.querySelector("#matrix-quantity-dialog");

    const quantity = dialog?.querySelector("[data-matrix-quantity]");

    const payload = form.querySelector("[data-matrix-payload]");
    const countInput = form.querySelector("[data-matrix-count]");
    const totalLabel = form.querySelector("[data-matrix-total]");
    const saveButton = form.querySelector("[data-save-matrix]");
    const clearButton = form.querySelector("[data-clear-matrix]");
    const errorBox = form.querySelector("[data-matrix-error]");

    const MAX = 200;

    const state = new Map(cells.map((cell) => [cell, 0]));

    let activeCell = null;
    let submitting = false;

    const freeCodes = (cell) => cell.dataset.free.split(",").filter(Boolean);

    const total = () => Array.from(state.values()).reduce((sum, value) => sum + value, 0);

    function showError(message = "") {
        if (!errorBox) return;

        errorBox.textContent = message;
        errorBox.hidden = message === "";
    }

    // ==========================================
    // 1. เลือกทีมใหม่ทั้งคอลัมน์
    // ==========================================

    function availableColumnCells(eventId) {
        return cells.filter(
            (cell) =>
                cell.dataset.event === eventId &&
                cell.dataset.empty === "1" &&
                state.get(cell) === 0 &&
                !cell.closest("[data-matrix-row]").hidden,
        );
    }

    // ==========================================
    // 2. อัปเดตการแสดงผล
    // ==========================================

    function render() {
        const selected = total();

        cells.forEach((cell) => {
            const count = state.get(cell);

            const pendingLabel = cell.querySelector("[data-pending-label]");

            pendingLabel.hidden = count === 0;

            pendingLabel.textContent = count > 0 ? `เพิ่มใหม่ ${count} ทีม` : "";

            cell.classList.toggle("bg-primary-soft", count > 0);

            cell.setAttribute(
                "aria-label",
                `${cell.dataset.teamName} — ` +
                    `${cell.dataset.eventName} ` +
                    `มีอยู่ ${cell.dataset.existing} ทีม ` +
                    `เลือกเพิ่ม ${count} ทีม`,
            );

            cell.disabled = !dialog;
        });

        columns.forEach((button) => {
            const available = availableColumnCells(button.dataset.columnSelect);

            button.disabled = available.length === 0;

            button.title = `เพิ่มหนึ่งทีมให้ ${available.length} ทีมหลัก ` + "ที่ยังไม่มีรายการในผลค้นหาปัจจุบัน";
        });

        if (totalLabel) {
            totalLabel.textContent = `เลือกเพิ่ม ${selected} ทีม`;
        }

        if (saveButton) {
            saveButton.disabled = selected === 0 || selected > MAX || submitting;

            saveButton.textContent = submitting
                ? "กำลังบันทึก..."
                : selected > 0
                  ? `บันทึก ${selected} ทีม`
                  : "บันทึกการจัดทีม";
        }

        if (clearButton) {
            clearButton.disabled = selected === 0;
        }
    }

    // ==========================================
    // 3. เปิด Dialog เลือกจำนวนทีม
    // ==========================================

    function openQuantity(cell) {
        if (!dialog || !quantity) return;

        activeCell = cell;

        showError();

        const current = state.get(cell);

        const remaining = MAX - total() + current;

        const maximum = Math.min(freeCodes(cell).length, remaining);

        dialog.querySelector("[data-matrix-team-name]").textContent = cell.dataset.teamName;

        dialog.querySelector("[data-matrix-event-name]").textContent = cell.dataset.eventName;

        dialog.querySelector("[data-matrix-existing-count]").textContent = `${cell.dataset.existing} ทีม`;

        quantity.replaceChildren();

        for (let i = 0; i <= maximum; i++) {
            const option = document.createElement("option");

            option.value = String(i);

            option.textContent = i === 0 ? "ไม่เพิ่มทีม" : `${i} ทีม`;

            quantity.append(option);
        }

        quantity.value = String(current > 0 ? current : Math.min(1, maximum));

        dialog.showModal();

        quantity.focus();
    }

    cells.forEach((cell) => {
        cell.addEventListener("click", () => {
            openQuantity(cell);
        });
    });

    // ยืนยันจำนวนที่เลือกเฉพาะช่องนี้

    dialog?.querySelector("[data-matrix-apply]").addEventListener("click", () => {
        if (!activeCell || !quantity) return;

        const next = Number(quantity.value);
        const current = state.get(activeCell);

        if (
            !Number.isInteger(next) ||
            next < 0 ||
            next > freeCodes(activeCell).length ||
            total() - current + next > MAX
        ) {
            return;
        }

        state.set(activeCell, next);

        render();

        dialog.close();
    });

    dialog?.querySelector("[data-matrix-cancel]").addEventListener("click", () => {
        dialog.close();
    });

    // คืน Focus ให้ปุ่มเดิมเมื่อปิด Dialog

    dialog?.addEventListener("close", () => {
        const previousCell = activeCell;

        activeCell = null;

        previousCell?.focus();
    });

    // ==========================================
    // 4. เพิ่มหลายทีมพร้อมกันทั้งคอลัมน์
    // ==========================================

    columns.forEach((button) => {
        button.addEventListener("click", () => {
            showError();

            const available = availableColumnCells(button.dataset.columnSelect);

            if (total() + available.length > MAX) {
                showError("เพิ่มได้สูงสุด 200 ทีมต่อครั้ง " + "กรุณาแบ่งบันทึกเป็นชุด");

                return;
            }

            available.forEach((cell) => {
                state.set(cell, 1);
            });

            render();
        });
    });

    // ==========================================
    // 5. ค้นหาทีม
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
    // 6. ล้างเฉพาะรายการที่ยังไม่บันทึก
    // ==========================================

    clearButton?.addEventListener("click", () => {
        cells.forEach((cell) => {
            state.set(cell, 0);
        });

        showError();

        render();
    });

    // ==========================================
    // 7. ส่งข้อมูลให้ Backend เดิม
    // ==========================================

    form.addEventListener("submit", (event) => {
        if (submitting) {
            event.preventDefault();
            return;
        }

        const entries = [];

        cells.forEach((cell) => {
            const count = state.get(cell);

            freeCodes(cell)
                .slice(0, count)
                .forEach((code) => {
                    entries.push({
                        tournament_sport_id: cell.dataset.event,
                        team_id: cell.dataset.team,
                        entry_code: code,
                    });
                });
        });

        if (entries.length === 0 || entries.length > MAX) {
            event.preventDefault();

            showError("กรุณาเลือกทีมก่อนบันทึก");

            return;
        }

        payload.value = JSON.stringify(entries);

        countInput.value = String(entries.length);

        submitting = true;

        render();
    });

    // เตือนก่อนออกจากหน้าที่มีรายการยังไม่บันทึก

    window.addEventListener("beforeunload", (event) => {
        if (!submitting && total() > 0) {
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
