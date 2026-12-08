/**
 * ค้นหาและเลือกบัญชีสำหรับเพิ่มทีมงาน
 * ใช้ Backend เดิมในการบันทึกสมาชิก
 */

(() => {
    "use strict";

    const form = document.querySelector("#staff-add-form");

    if (!form) return;

    const find = (selector) => form.querySelector(selector);

    const search = find("[data-staff-search]");
    const searchBlock = find("[data-search-block]");
    const searchButton = find("[data-search-button]");
    const message = find("[data-search-message]");
    const results = find("[data-search-results]");

    const email = find("[data-staff-email]");
    const selected = find("[data-selected-account]");
    const selectedName = find("[data-selected-name]");
    const selectedEmail = find("[data-selected-email]");

    const changeButton = find("[data-change-account]");
    const saveButton = find("[data-add-staff]");

    let controller = null;
    let submitting = false;

    function updateButton() {
        saveButton.disabled = submitting || !email.value || !find('[name="role_code"]:checked');

        searchButton.disabled = search.value.trim().length < 2 || controller !== null;
    }

    function showMessage(text) {
        message.textContent = text;
    }

    function cancelRequest() {
        controller?.abort();
        controller = null;

        updateButton();
    }

    // ==========================================
    // 1. เลือกบัญชี
    // ==========================================

    function selectAccount(user) {
        email.value = user.email;

        selectedName.textContent = user.display_name || user.email;

        selectedEmail.textContent = user.email;

        selected.hidden = false;
        searchBlock.hidden = true;

        results.replaceChildren();

        updateButton();
    }

    function clearSelection() {
        cancelRequest();

        email.value = "";
        search.value = "";

        selected.hidden = true;
        searchBlock.hidden = false;

        results.hidden = true;
        results.replaceChildren();

        showMessage("ระบุชื่อหรืออีเมลอย่างน้อย 2 ตัวอักษร");

        updateButton();
    }

    // ==========================================
    // 2. แสดงผลการค้นหา
    // ==========================================

    function renderUsers(users) {
        results.replaceChildren();

        results.hidden = users.length === 0;

        if (users.length === 0) {
            showMessage("ไม่พบบัญชีที่สามารถเพิ่มเป็นทีมงานได้");

            return;
        }

        showMessage(users.length === 20 ? "แสดง 20 รายการแรก กรุณาระบุคำค้นเพิ่มเติม" : `พบ ${users.length} บัญชี`);

        users.forEach((user) => {
            const button = document.createElement("button");

            button.type = "button";

            button.className =
                "flex w-full items-center gap-3 " +
                "border-b border-border p-3 text-left " +
                "last:border-b-0 hover:bg-primary-soft";

            const avatar = document.createElement("span");

            avatar.className =
                "flex h-10 w-10 shrink-0 items-center " +
                "justify-center rounded-full " +
                "bg-primary-soft text-primary";

            const icon = document.createElement("i");

            icon.className = "fa-solid fa-user";
            icon.setAttribute("aria-hidden", "true");

            avatar.append(icon);

            const details = document.createElement("span");

            details.className = "min-w-0 flex-1";

            const name = document.createElement("span");

            name.className = "block wrap-break-word text-menu font-medium";

            name.textContent = user.display_name;

            const address = document.createElement("span");

            address.className = "block wrap-break-word text-caption text-muted";

            address.textContent = user.email;

            details.append(name, address);

            button.append(avatar, details);

            button.addEventListener("click", () => {
                selectAccount(user);
            });

            results.append(button);
        });
    }

    // ==========================================
    // 3. ค้นหาผ่าน Endpoint
    // ==========================================

    async function searchAccounts() {
        const keyword = search.value.trim();

        if (keyword.length < 2) return;

        cancelRequest();

        const request = new AbortController();

        controller = request;

        results.hidden = true;
        results.replaceChildren();

        showMessage("กำลังค้นหาบัญชี...");

        updateButton();

        const body = new URLSearchParams();

        body.set("q", keyword);

        body.set("csrf_token", find('[name="csrf_token"]').value);

        try {
            const response = await fetch(form.dataset.searchUrl, {
                method: "POST",
                body,
                credentials: "same-origin",
                cache: "no-store",
                signal: request.signal,
            });

            const data = await response.json();

            if (controller !== request) return;

            if (!response.ok) {
                throw new Error(data.error || "ค้นหาไม่สำเร็จ");
            }

            renderUsers(Array.isArray(data.users) ? data.users : []);
        } catch (error) {
            if (controller === request && error.name !== "AbortError") {
                showMessage(error.message || "ค้นหาไม่สำเร็จ");
            }
        } finally {
            if (controller === request) {
                controller = null;
                updateButton();
            }
        }
    }

    // ==========================================
    // 4. Event Listeners
    // ==========================================

    search.addEventListener("input", () => {
        cancelRequest();

        results.hidden = true;
        results.replaceChildren();

        showMessage(search.value.trim().length < 2 ? "ระบุคำค้นอย่างน้อย 2 ตัวอักษร" : "กดค้นหาบัญชี");

        updateButton();
    });

    search.addEventListener("keydown", (event) => {
        if (event.key === "Enter") {
            event.preventDefault();
            searchAccounts();
        }
    });

    searchButton.addEventListener("click", searchAccounts);

    changeButton.addEventListener("click", () => {
        clearSelection();
        search.focus();
    });

    form.querySelectorAll('[name="role_code"]').forEach((radio) => {
        radio.addEventListener("change", updateButton);
    });

    // ==========================================
    // 5. บันทึกผ่าน Staff Controller เดิม
    // ==========================================

    form.addEventListener("submit", (event) => {
        if (submitting || !email.value || !find('[name="role_code"]:checked')) {
            event.preventDefault();
            return;
        }

        submitting = true;

        saveButton.textContent = "กำลังเพิ่มทีมงาน...";

        updateButton();
    });

    form.closest("dialog")?.addEventListener("close", () => {
        if (submitting) return;

        clearSelection();

        form.querySelectorAll('[name="role_code"]').forEach((radio) => {
            radio.checked = false;
        });

        updateButton();
    });

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    // คืนค่าอีเมลเมื่อ Backend ปฏิเสธฟอร์ม

    if (email.value) {
        selectAccount({
            display_name: "บัญชีที่เลือกไว้",
            email: email.value,
        });
    }

    updateButton();
})();
