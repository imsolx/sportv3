/**
 * Sport Selection Workspace
 *
 * - เลือกประเภทการแข่งขันจากหลายชนิดกีฬา
 * - จดจำรายการเมื่อสลับชนิดกีฬา
 * - สร้างชื่อรายการอัตโนมัติ
 * - ป้องกันรายการซ้ำเบื้องต้น
 * - ส่งข้อมูลตาม Contract ของ Backend เดิม
 */

(() => {
    "use strict";

    const form = document.querySelector("#sport-bulk-form");

    if (!form) return;

    const find = (selector) => form.querySelector(selector);

    const catalog = JSON.parse(form.dataset.catalog);
    const existing = JSON.parse(form.dataset.existing);
    const initial = JSON.parse(form.dataset.initial);

    const sportList = find("[data-sport-list]");
    const sportSearch = find("[data-sport-search]");
    const sportTitle = find("[data-sport-title]");
    const eventOptions = find("[data-event-options]");
    const selectedList = find("[data-selected-list]");

    const customCategory = find("[data-custom-category]");
    const customName = find("[data-custom-name]");
    const addCustom = find("[data-add-custom]");

    const countLabel = find("[data-event-count]");
    const countInput = find("[data-batch-count]");
    const payload = find("[data-payload]");
    const saveButton = find("[data-save-sports]");
    const errorBox = find("[data-picker-error]");

    const MAX = 50;

    const sports = new Map(catalog.map((sport) => [sport.id, sport]));

    let currentSportId = catalog[0]?.id ?? null;

    const selected = new Map();

    const normalize = (value) =>
        String(value ?? "")
            .trim()
            .toLocaleLowerCase("th");

    // ใช้ชนิดกีฬา ชื่อ และประเภทเป็น Identity
    const identity = (event) =>
        JSON.stringify([String(event.sport_id), normalize(event.display_name), normalize(event.category_label)]);

    const existingKeys = new Set(existing.map(identity));

    // คืนข้อมูลเมื่อ Backend ส่ง Validation Error กลับมา
    initial.forEach((event) => {
        if (!event.sport_id || !event.display_name) return;

        selected.set(identity(event), {
            sport_id: String(event.sport_id),
            display_name: event.display_name,
            category_label: event.category_label ?? "",
            event_code: event.event_code ?? "",
        });
    });

    function showError(message = "") {
        errorBox.textContent = message;
        errorBox.hidden = message === "";
    }

    // สร้าง DOM โดยไม่ใช้ innerHTML กับข้อมูลผู้ใช้
    function element(tag, className = "", text = "") {
        const node = document.createElement(tag);

        node.className = className;
        node.textContent = text;

        return node;
    }

    function button(text, className, onClick) {
        const node = element("button", className, text);

        node.type = "button";
        node.addEventListener("click", onClick);

        return node;
    }

    function createEvent(sport, category, custom = "") {
        return {
            sport_id: sport.id,
            category_label: category.trim(),
            display_name: custom.trim() || [sport.name, category.trim()].filter(Boolean).join(" "),
            event_code: "",
        };
    }

    function hasCustomDraft() {
        return customCategory.value.trim() !== "" || customName.value.trim() !== "";
    }

    function selectSport(id) {
        if (id === currentSportId) return;

        if (hasCustomDraft()) {
            showError("กรุณาเพิ่มประเภทที่กำลังกรอก หรือล้างข้อความก่อนเปลี่ยนกีฬา");

            return;
        }

        currentSportId = id;

        showError();
        renderSports();
        renderOptions();
    }

    function addEvent(event) {
        const key = identity(event);

        if (existingKeys.has(key)) {
            showError("มีรายการแข่งขันนี้ในโครงการแล้ว");
            return false;
        }

        if (selected.has(key)) {
            showError("เลือกรายการแข่งขันนี้แล้ว");
            return false;
        }

        if (selected.size >= MAX) {
            showError("เพิ่มได้สูงสุด 50 รายการต่อครั้ง");
            return false;
        }

        selected.set(key, event);

        showError();

        return true;
    }

    // ==========================================
    // 1. แสดงคลังชนิดกีฬา
    // ==========================================

    function renderSports() {
        sportList.replaceChildren();

        const keyword = normalize(sportSearch.value);

        catalog
            .filter((sport) => normalize(sport.name).includes(keyword))
            .forEach((sport) => {
                const active = sport.id === currentSportId;

                const count = [...selected.values()].filter((event) => event.sport_id === sport.id).length;

                const row = button(
                    "",
                    "flex min-h-control w-full items-center gap-2 " +
                        "rounded-control px-3 py-2 text-left text-menu " +
                        (active ? "bg-primary-soft font-medium text-primary" : "text-foreground hover:bg-nav-hover"),
                    () => {
                        selectSport(sport.id);

                        sportList.querySelector('[aria-pressed="true"]')?.focus();
                    },
                );

                row.setAttribute("aria-pressed", String(active));

                row.append(element("span", "min-w-0 flex-1 break-words", sport.name));

                if (count > 0) {
                    row.append(element("span", "text-caption text-primary", String(count)));
                }

                sportList.append(row);
            });

        if (sportList.children.length === 0) {
            sportList.append(element("p", "p-3 text-menu text-muted", "ไม่พบชนิดกีฬา"));
        }
    }

    // ==========================================
    // 2. แสดงประเภทการแข่งขัน
    // ==========================================

    function renderOptions() {
        eventOptions.replaceChildren();

        const sport = sports.get(currentSportId);

        if (!sport) {
            sportTitle.textContent = "ไม่พบชนิดกีฬา";
            addCustom.disabled = true;
            return;
        }

        addCustom.disabled = false;

        sportTitle.textContent = sport.name;

        const options = sport.presets.length ? sport.presets : ["ทั่วไป"];

        options.forEach((category) => {
            const event = createEvent(sport, category);
            const key = identity(event);

            const alreadyExists = existingKeys.has(key);

            const label = element(
                "label",
                "flex min-h-control cursor-pointer items-center gap-3 " +
                    "rounded-control px-3 py-2 text-menu hover:bg-background",
            );

            const checkbox = document.createElement("input");

            checkbox.type = "checkbox";
            checkbox.className = "h-5 w-5 shrink-0 accent-primary";

            checkbox.checked = alreadyExists || selected.has(key);

            checkbox.disabled = alreadyExists;

            checkbox.addEventListener("change", () => {
                showError();

                if (checkbox.checked) {
                    if (!addEvent(event)) {
                        checkbox.checked = false;
                    }
                } else {
                    selected.delete(key);
                }

                renderSports();
                renderSummary();
            });

            label.append(checkbox, element("span", "flex-1", category));

            if (alreadyExists) {
                label.append(element("span", "text-caption text-muted", "มีแล้ว"));
            }

            eventOptions.append(label);
        });
    }

    // ==========================================
    // 3. สรุปรายการที่เลือก
    // ==========================================

    function renderSummary() {
        selectedList.replaceChildren();

        let invalid = false;

        selected.forEach((event, key) => {
            const unavailable = !sports.has(event.sport_id) || existingKeys.has(key);

            invalid ||= unavailable;

            const row = element("div", "flex items-center gap-3 rounded-control " + "bg-background px-3 py-2");

            const info = element("div", "min-w-0 flex-1");

            info.append(element("p", "break-words text-menu", event.display_name));

            if (unavailable) {
                info.append(element("p", "text-caption text-warning", "รายการนี้ไม่พร้อมใช้งานหรือมีอยู่แล้ว"));
            }

            const remove = button(
                "นำออก",
                "min-h-10 rounded-control px-2 text-caption " + "text-muted hover:text-danger",
                () => {
                    selected.delete(key);

                    showError();
                    renderSports();
                    renderOptions();
                    renderSummary();

                    sportSearch.focus();
                },
            );

            remove.setAttribute("aria-label", "นำ " + event.display_name + " ออก");

            row.append(info, remove);
            selectedList.append(row);
        });

        const count = selected.size;

        const sportCount = new Set([...selected.values()].map((event) => event.sport_id)).size;

        countInput.value = String(count);

        countLabel.textContent = `${sportCount} ชนิดกีฬา · ${count} รายการแข่งขัน`;

        saveButton.textContent = count > 0 ? `เพิ่ม ${count} รายการ` : "เพิ่มกีฬา";

        saveButton.disabled = count === 0 || count > MAX || invalid;

        if (count === 0) {
            selectedList.append(element("p", "py-2 text-menu text-muted", "ยังไม่ได้เลือกรายการแข่งขัน"));
        }
    }

    // ==========================================
    // 4. เพิ่มประเภทกำหนดเอง
    // ==========================================

    addCustom.addEventListener("click", () => {
        const sport = sports.get(currentSportId);
        const category = customCategory.value.trim();

        if (!sport) return;

        if (category === "") {
            showError("กรุณาระบุประเภทการแข่งขัน");
            customCategory.focus();
            return;
        }

        const event = createEvent(sport, category, customName.value);

        if (Array.from(event.display_name).length > 160) {
            showError("ชื่อรายการแข่งขันยาวเกินกำหนด");
            return;
        }

        if (!addEvent(event)) return;

        customCategory.value = "";
        customName.value = "";

        renderSports();
        renderOptions();
        renderSummary();

        customCategory.focus();
    });

    [customCategory, customName].forEach((input) => {
        input.addEventListener("keydown", (event) => {
            if (event.key === "Enter") {
                event.preventDefault();
                addCustom.click();
            }
        });
    });

    sportSearch.addEventListener("input", renderSports);

    sportSearch.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
        }
    });

    // ==========================================
    // 5. ส่งข้อมูลให้ Backend เดิม
    // ==========================================

    form.addEventListener("submit", (event) => {
        if (hasCustomDraft()) {
            event.preventDefault();

            showError("ยังมีประเภทกำหนดเองที่ไม่ได้เพิ่มลงรายการ");

            return;
        }

        const rows = [...selected.values()];

        if (
            saveButton.disabled ||
            rows.length < 1 ||
            rows.length > MAX ||
            rows.some((row) => !sports.has(row.sport_id) || existingKeys.has(identity(row)))
        ) {
            event.preventDefault();

            showError("กรุณาตรวจสอบรายการที่เลือก");

            return;
        }

        payload.replaceChildren();

        rows.forEach((row, index) => {
            Object.entries(row).forEach(([key, value]) => {
                const input = document.createElement("input");

                input.type = "hidden";
                input.name = `events[${index}][${key}]`;
                input.value = String(value ?? "");

                payload.append(input);
            });
        });

        countInput.value = String(rows.length);

        saveButton.disabled = true;
        saveButton.textContent = "กำลังบันทึก...";
    });

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    renderSports();
    renderOptions();
    renderSummary();
})();
