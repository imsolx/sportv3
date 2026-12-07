/**
 * Team Assignment Matrix
 * จัดการรายการที่เลือกบน Client ก่อนส่ง POST
 */

(() => {
    "use strict";

    const form = document.querySelector("#team-matrix-form");

    if (!form) return;

    const cells = Array.from(form.querySelectorAll("[data-matrix-cell]"));

    const columns = Array.from(form.querySelectorAll("[data-column-select]"));

    const rows = Array.from(form.querySelectorAll("[data-matrix-row]"));

    const search = document.querySelector("#matrix-search");

    const payload = form.querySelector("[data-matrix-payload]");
    const countInput = form.querySelector("[data-matrix-count]");
    const totalLabel = form.querySelector("[data-matrix-total]");
    const saveButton = form.querySelector("[data-save-matrix]");
    const clearButton = form.querySelector("[data-clear-matrix]");
    const errorBox = form.querySelector("[data-matrix-error]");

    const MAX = 200;
    let submitting = false;

    const state = new Map();

    cells.forEach((cell) => {
        state.set(cell, 0);
    });

    const freeCodes = (cell) => cell.dataset.free.split(",").filter(Boolean);

    const total = () => Array.from(state.values()).reduce((sum, n) => sum + n, 0);

    function showError(message = "") {
        if (!errorBox) return;

        errorBox.textContent = message;
        errorBox.hidden = message === "";
    }

    function visibleColumnCells(eventId) {
        return cells.filter(
            (cell) =>
                cell.dataset.event === eventId &&
                cell.dataset.empty === "1" &&
                !cell.closest("[data-matrix-row]").hidden,
        );
    }

    function render() {
        const selected = total();

        cells.forEach((cell) => {
            const quantity = state.get(cell);
            const codes = freeCodes(cell);

            const checkbox = cell.querySelector("[data-pick]");
            const minus = cell.querySelector("[data-minus]");
            const plus = cell.querySelector("[data-plus]");

            checkbox.checked = quantity > 0;

            checkbox.disabled = quantity === 0 && selected >= MAX;

            minus.disabled = quantity <= 0;

            plus.disabled = quantity >= codes.length || selected >= MAX;

            cell.querySelector("[data-quantity]").textContent = String(quantity);

            cell.querySelector("[data-new-codes]").textContent =
                quantity > 0 ? "เพิ่ม " + codes.slice(0, quantity).join(", ") : "";
        });

        columns.forEach((column) => {
            const group = visibleColumnCells(column.dataset.columnSelect);

            const checked = group.filter((cell) => state.get(cell) > 0).length;

            column.disabled = group.length === 0;

            column.checked = group.length > 0 && checked === group.length;

            column.indeterminate = checked > 0 && checked < group.length;
        });

        if (totalLabel) {
            totalLabel.textContent = `เลือกเพิ่ม ${selected} รายการ`;
        }

        if (saveButton) {
            saveButton.disabled = selected === 0 || selected > MAX;
        }

        if (clearButton) {
            clearButton.disabled = selected === 0;
        }
    }

    function setQuantity(cell, next) {
        showError();

        const current = state.get(cell);
        const max = freeCodes(cell).length;

        next = Math.max(0, Math.min(next, max));

        if (total() - current + next > MAX) {
            showError("เพิ่มทีมได้ครั้งละไม่เกิน 200 รายการ");

            render();
            return;
        }

        state.set(cell, next);

        render();
    }

    // เลือกทีม เพิ่มทีมย่อย และลดจำนวนทีมที่กำลังเลือก

    cells.forEach((cell) => {
        cell.querySelector("[data-pick]").addEventListener("change", (event) => {
            setQuantity(cell, event.target.checked ? Math.max(1, state.get(cell)) : 0);
        });

        cell.querySelector("[data-plus]").addEventListener("click", () => {
            setQuantity(cell, state.get(cell) + 1);
        });

        cell.querySelector("[data-minus]").addEventListener("click", () => {
            setQuantity(cell, state.get(cell) - 1);
        });
    });

    // เลือกพร้อมกันทั้งคอลัมน์
    // เฉพาะทีมที่ยังไม่มีรายการเดิมและอยู่ในผลค้นหาปัจจุบัน

    columns.forEach((column) => {
        column.addEventListener("change", () => {
            showError();

            const group = visibleColumnCells(column.dataset.columnSelect);

            if (column.checked) {
                const additional = group.filter((cell) => state.get(cell) === 0).length;

                if (total() + additional > MAX) {
                    showError("จำนวนที่เลือกเกิน 200 รายการ");

                    render();
                    return;
                }

                group.forEach((cell) => {
                    if (state.get(cell) === 0) {
                        state.set(cell, 1);
                    }
                });
            } else {
                group.forEach((cell) => {
                    state.set(cell, 0);
                });
            }

            render();
        });
    });

    // ค้นหาทีมโดยไม่ล้างรายการที่เลือกไว้

    search?.addEventListener("input", () => {
        const keyword = search.value.trim().toLocaleLowerCase("th");

        rows.forEach((row) => {
            const name = row.dataset.search.toLocaleLowerCase("th");

            row.hidden = !name.includes(keyword);
        });

        render();
    });

    // ล้างเฉพาะรายการใหม่ ไม่แก้ข้อมูลในฐานข้อมูล

    clearButton?.addEventListener("click", () => {
        cells.forEach((cell) => {
            state.set(cell, 0);
        });

        showError();
        render();
    });

    // สร้าง POST Payload
    // ส่ง ID เป็น String เพื่อรองรับ BIGINT UNSIGNED

    form.addEventListener("submit", (event) => {
        const entries = [];

        cells.forEach((cell) => {
            const quantity = state.get(cell);

            const codes = freeCodes(cell).slice(0, quantity);

            codes.forEach((code) => {
                entries.push({
                    tournament_sport_id: cell.dataset.event,
                    team_id: cell.dataset.team,
                    entry_code: code,
                });
            });
        });

        if (entries.length < 1 || entries.length > MAX) {
            event.preventDefault();

            showError("กรุณาเลือกทีมก่อนบันทึก");

            return;
        }

        payload.value = JSON.stringify(entries);
        countInput.value = String(entries.length);

        submitting = true;

        if (saveButton) {
            saveButton.disabled = true;
            saveButton.textContent = "กำลังบันทึก...";
        }
    });

    // เตือนเมื่อออกจากหน้าทั้งที่ยังไม่ได้บันทึก

    window.addEventListener("beforeunload", (event) => {
        if (!submitting && total() > 0) {
            event.preventDefault();
            event.returnValue = "";
        }
    });

    // รองรับกรณีกด Back กลับมาจาก Browser Cache

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    render();
})();
