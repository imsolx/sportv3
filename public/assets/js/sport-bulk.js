/**
 * จัดการฟอร์มเพิ่มรายการกีฬาแบบหลายรายการ
 */
(() => {
    "use strict";

    const form = document.querySelector("#sport-bulk-form");

    if (!form) return;

    const container = form.querySelector("[data-event-rows]");
    const template = form.querySelector("[data-event-template]");
    const addButton = form.querySelector("[data-add-row]");
    const countInput = form.querySelector("[data-batch-count]");
    const countLabel = form.querySelector("[data-event-count]");

    const MAX_ROWS = 50;

    const getRows = () => Array.from(container.querySelectorAll("[data-event-row]"));

    // จัดลำดับชื่อ Input และจำนวนรายการให้ตรงกับ Backend
    function refresh() {
        const rows = getRows();

        rows.forEach((row, index) => {
            row.querySelectorAll("[data-field]").forEach((field) => {
                field.name = `events[${index}][${field.dataset.field}]`;
            });

            row.querySelector("[data-row-label]").textContent = `รายการแข่งขันที่ ${index + 1}`;

            row.querySelector("[data-remove-row]").disabled = rows.length === 1;
        });

        countInput.value = String(rows.length);

        countLabel.textContent = `${rows.length} รายการแข่งขัน`;

        addButton.disabled = rows.length >= MAX_ROWS;
    }

    // สร้างชื่อรายการจากชนิดกีฬาและประเภท
    // ไม่เขียนทับชื่อที่ผู้ใช้แก้เอง
    function suggestName(row) {
        const sport = row.querySelector('[data-field="sport_id"]');

        const category = row.querySelector('[data-field="category_label"]');

        const name = row.querySelector('[data-field="display_name"]');

        const selected = sport.selectedOptions[0];

        const sportName = selected?.dataset.sportName || "";

        if (!sportName) return;

        if (name.value !== "" && name.value !== name.dataset.autoName) {
            return;
        }

        const generated = [sportName, category.value.trim()].filter(Boolean).join(" ");

        name.value = generated;
        name.dataset.autoName = generated;
    }

    addButton.addEventListener("click", () => {
        const rows = getRows();

        if (rows.length >= MAX_ROWS) return;

        const previous = rows[rows.length - 1];

        const previousSport = previous.querySelector('[data-field="sport_id"]').value;

        const fragment = template.content.cloneNode(true);

        const row = fragment.querySelector("[data-event-row]");

        row.querySelector('[data-field="sport_id"]').value = previousSport;

        container.appendChild(fragment);

        suggestName(row);
        refresh();

        row.querySelector('[data-field="category_label"]').focus();
    });

    container.addEventListener("click", (event) => {
        const button = event.target.closest("[data-remove-row]");

        if (!button || getRows().length <= 1) return;

        button.closest("[data-event-row]").remove();

        refresh();

        addButton.focus();
    });

    container.addEventListener("change", (event) => {
        if (event.target.dataset.field === "sport_id") {
            suggestName(event.target.closest("[data-event-row]"));
        }
    });

    container.addEventListener("input", (event) => {
        if (event.target.dataset.field === "category_label") {
            suggestName(event.target.closest("[data-event-row]"));
        }
    });

    form.addEventListener("submit", refresh);

    refresh();
})();
