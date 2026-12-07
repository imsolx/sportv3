/**
 * Competition Setup Wizard
 *
 * สร้างแผนใน Browser ก่อนบันทึกจริง
 * รองรับจัดอัตโนมัติ สุ่ม และแบ่งกลุ่มเอง
 */

(() => {
    "use strict";

    const form = document.querySelector("#competition-wizard");

    if (!form) return;

    const find = (selector) => form.querySelector(selector);

    const panels = [...form.querySelectorAll("[data-step-panel]")];
    const indicators = [...form.querySelectorAll("[data-step-indicator]")];
    const teams = [...form.querySelectorAll("[data-team-option]")];

    const teamNames = new Map(teams.map((team) => [team.value, team.dataset.teamName]));
    const uniqueTeamCount = new Set(teams.map((team) => team.dataset.teamId)).size;

    const nameInput = find('[name="name"]');
    const countLabel = find("[data-team-count]");
    const selectTeams = find("[data-select-teams]");

    const groupControl = find("[data-group-control]");
    const groupCount = find("[data-group-count]");
    const method = find("[data-draw-method]");
    const description = find("[data-method-description]");
    const redraw = find("[data-redraw]");
    const groupPreview = find("[data-group-preview]");

    const previewTitle = find("[data-preview-title]");
    const previewSummary = find("[data-preview-summary]");
    const matchPreview = find("[data-match-preview]");
    const payload = find("[data-plan-json]");

    const back = find("[data-wizard-back]");
    const next = find("[data-wizard-next]");
    const save = find("[data-wizard-save]");
    const cancel = find("[data-wizard-cancel]");
    const errorBox = find("[data-wizard-error]");

    const MAX_TEAMS = 32;

    let step = 0;
    let plan = [];
    let signature = "";
    let submitting = false;

    const selectedTeams = () => teams.filter((team) => team.checked);
    const selectedIds = () => selectedTeams().map((team) => team.value);

    const mode = () => find('[name="mode"]:checked').value;

    const groupName = (index) => "กลุ่ม " + String.fromCharCode(65 + index);

    function element(tag, className = "", text = "") {
        const node = document.createElement(tag);

        node.className = className;
        node.textContent = text;

        return node;
    }

    function showError(message = "") {
        errorBox.textContent = message;
        errorBox.hidden = message === "";

        if (message) {
            errorBox.focus();
        }
    }

    // ==========================================
    // 1. Wizard Navigation
    // ==========================================

    function showStep(index) {
        step = index;

        showError();

        panels.forEach((panel, i) => {
            panel.hidden = i !== step;
        });

        indicators.forEach((item, i) => {
            item.classList.toggle("border-primary", i === step);

            item.classList.toggle("border-border", i !== step);

            item.classList.toggle("text-primary", i === step);

            item.classList.toggle("text-muted", i !== step);

            if (i === step) {
                item.setAttribute("aria-current", "step");
            } else {
                item.removeAttribute("aria-current");
            }
        });

        back.hidden = step === 0;
        next.hidden = step === 2;
        save.hidden = step !== 2;
        save.disabled = step !== 2 || submitting;

        next.textContent = step === 1 ? "ตรวจสอบแผน" : "ถัดไป";
    }

    // ==========================================
    // 2. Team Selection
    // ==========================================

    function updateTeams() {
        const selectedTeamIds = new Set(selectedTeams().map((team) => team.dataset.teamId));
        const count = selectedTeamIds.size;

        countLabel.textContent = `เลือกแล้ว ${count} ทีม`;

        selectTeams.textContent = count === uniqueTeamCount ? "ล้างที่เลือก" : "เลือกทั้งหมด";

        teams.forEach((team) => {
            team.disabled = !team.checked
                && (count >= MAX_TEAMS || selectedTeamIds.has(team.dataset.teamId));
        });
    }

    teams.forEach((team) => {
        team.addEventListener("change", () => {
            showError();
            updateTeams();
        });
    });

    selectTeams.addEventListener("click", () => {
        showError();

        if (selectedIds().length === uniqueTeamCount) {
            teams.forEach((team) => {
                team.checked = false;
            });
        } else if (uniqueTeamCount <= MAX_TEAMS) {
            const selectedTeamIds = new Set(selectedTeams().map((team) => team.dataset.teamId));
            teams.forEach((team) => {
                if (!selectedTeamIds.has(team.dataset.teamId)) {
                    team.checked = true;
                    selectedTeamIds.add(team.dataset.teamId);
                }
            });
        } else {
            showError("กรุณาเลือกทีมไม่เกิน 32 ทีมต่อรอบ");
        }

        updateTeams();
    });

    // ==========================================
    // 3. Draw Methods
    // ==========================================

    function randomBelow(limit) {
        const buffer = new Uint32Array(1);
        const range = 2 ** 32;
        const upper = range - (range % limit);

        do {
            crypto.getRandomValues(buffer);
        } while (buffer[0] >= upper);

        return buffer[0] % limit;
    }

    function shuffle(values) {
        const result = [...values];

        for (let i = result.length - 1; i > 0; i--) {
            const j = randomBelow(i + 1);

            [result[i], result[j]] = [result[j], result[i]];
        }

        return result;
    }

    function buildPlan() {
        const ids = selectedIds();

        const ordered = method.value === "RANDOM" ? shuffle(ids) : ids;

        const count = mode() === "GROUP" ? Number(groupCount.value) : 1;

        plan = Array.from({ length: count }, () => []);

        ordered.forEach((id, index) => {
            plan[index % count].push(id);
        });

        renderGroups();
    }

    function setupDraw() {
        const ids = selectedIds();

        const key = JSON.stringify([mode(), ids]);

        // ไม่ล้างแผนเดิมถ้าย้อนกลับโดยไม่ได้เปลี่ยนทีม
        if (signature === key && plan.length > 0) {
            renderGroups();
            return;
        }

        signature = key;

        const grouped = mode() === "GROUP";

        groupControl.hidden = !grouped;

        method.querySelector('[value="MANUAL"]').disabled = !grouped;

        method.value = "AUTO";

        groupCount.replaceChildren();

        if (grouped) {
            const maximum = Math.min(16, Math.floor(ids.length / 2));

            for (let i = 2; i <= maximum; i++) {
                const option = document.createElement("option");

                option.value = String(i);
                option.textContent = `${i} กลุ่ม`;

                groupCount.append(option);
            }
        } else {
            const option = document.createElement("option");

            option.value = "1";
            option.textContent = "ไม่แบ่งกลุ่ม";

            groupCount.append(option);
        }

        buildPlan();
    }

    // ==========================================
    // 4. Group Preview / Manual Assignment
    // ==========================================

    function groupSummary() {
        return plan.map((group, index) => `${groupName(index)} ${group.length} ทีม`).join(" · ");
    }

    function renderGroups() {
        groupPreview.replaceChildren();

        redraw.hidden = method.value !== "RANDOM";

        if (method.value === "MANUAL") {
            description.textContent = "เลือกกลุ่มให้แต่ละทีม " + "โดยแต่ละกลุ่มต้องมีอย่างน้อย 2 ทีม";

            const summary = element("p", "text-menu font-medium", groupSummary());

            groupPreview.append(summary);

            selectedIds().forEach((id) => {
                const currentGroup = plan.findIndex((group) => group.includes(id));

                const row = element(
                    "label",
                    "flex flex-wrap items-center justify-between gap-3 " + "rounded-control border border-border p-3",
                );

                const label = element("span", "min-w-0 flex-1 break-words text-menu", teamNames.get(id));

                const select = element(
                    "select",
                    "min-h-control w-36 rounded-control border " + "border-border bg-surface px-3 text-menu",
                );

                plan.forEach((group, index) => {
                    const option = document.createElement("option");

                    option.value = String(index);
                    option.textContent = groupName(index);

                    select.append(option);
                });

                select.value = String(currentGroup);

                select.addEventListener("change", () => {
                    const target = Number(select.value);

                    plan = plan.map((group) => group.filter((member) => member !== id));

                    plan[target].push(id);

                    summary.textContent = groupSummary();

                    showError();
                });

                row.append(label, select);
                groupPreview.append(row);
            });

            return;
        }

        description.textContent =
            method.value === "RANDOM"
                ? "ระบบสุ่มลำดับทีม คุณสามารถสุ่มใหม่ก่อนยืนยันได้"
                : "ระบบจัดทีมตามลำดับที่แสดงและกระจายจำนวนทีมให้ใกล้เคียงกัน";

        const grid = element("div", "grid gap-3 sm:grid-cols-2");

        plan.forEach((group, index) => {
            const card = element("div", "overflow-hidden rounded-card border border-border");

            const header = element(
                "div",
                "bg-background px-4 py-3 text-menu font-medium",
                (plan.length === 1 ? "ทีมแข่งขัน" : groupName(index)) + ` · ${group.length} ทีม`,
            );

            card.append(header);

            group.forEach((id) => {
                card.append(element("p", "border-t border-border px-4 py-3 text-menu", teamNames.get(id)));
            });

            grid.append(card);
        });

        groupPreview.append(grid);
    }

    method.addEventListener("change", () => {
        showError();
        buildPlan();
    });

    groupCount.addEventListener("change", () => {
        showError();
        buildPlan();
    });

    redraw.addEventListener("click", () => {
        showError();
        buildPlan();
    });

    // ==========================================
    // 5. Validate Plan
    // ==========================================

    function validatePlan() {
        const selected = selectedTeams();
        if (new Set(selected.map((team) => team.dataset.teamId)).size !== selected.length) {
            showError("เลือกได้เพียงหนึ่งรายการต่อทีม");
            return false;
        }
        const ids = selectedIds();
        const assigned = plan.flat();

        if (
            plan.length < 1 ||
            plan.length > 16 ||
            (mode() === "LEAGUE" && plan.length !== 1) ||
            (mode() === "GROUP" && plan.length < 2) ||
            plan.some((group) => group.length < 2)
        ) {
            showError("แต่ละกลุ่มต้องมีอย่างน้อย 2 ทีม");
            return false;
        }

        if (
            ids.length !== assigned.length ||
            new Set(assigned).size !== assigned.length ||
            assigned.some((id) => !ids.includes(id))
        ) {
            showError("จัดทีมไม่ครบหรือพบทีมซ้ำ");
            return false;
        }

        return true;
    }

    // ==========================================
    // 6. Round Robin Preview
    // ใช้ Circle Method ตรงกับ PHP Repository
    // ==========================================

    function roundRobin(entries) {
        const rotation = [...entries];
        const matches = [];

        if (rotation.length % 2 !== 0) {
            rotation.push(null);
        }

        const size = rotation.length;

        for (let round = 1; round < size; round++) {
            for (let i = 0; i < size / 2; i++) {
                const a = rotation[i];
                const b = rotation[size - 1 - i];

                if (a === null || b === null) continue;

                matches.push({
                    round,
                    a,
                    b,
                });
            }

            rotation.splice(1, 0, rotation.pop());
        }

        return matches;
    }

    function renderMatchPreview() {
        matchPreview.replaceChildren();

        let count = 0;

        plan.forEach((group, index) => {
            const matches = roundRobin(group);

            matches.forEach((match) => {
                const row = element("tr", "border-t border-border");

                row.append(
                    element("td", "p-3", plan.length === 1 ? "—" : groupName(index)),

                    element("td", "p-3 tabular-nums", String(match.round)),

                    element("td", "p-3 font-medium", teamNames.get(match.a) + " VS " + teamNames.get(match.b)),
                );

                matchPreview.append(row);

                count++;
            });
        });

        previewTitle.textContent = nameInput.value.trim();

        previewSummary.textContent =
            `${selectedIds().length} ทีม · ` +
            (plan.length > 1 ? `${plan.length} กลุ่ม · ` : "พบกันหมด · ") +
            `${count} แมตช์`;
    }

    // ==========================================
    // 7. Next / Back
    // ==========================================

    next.addEventListener("click", () => {
        showError();

        if (step === 0) {
            const count = selectedIds().length;

            if (!nameInput.value.trim()) {
                showError("กรุณาระบุชื่อรอบแข่งขัน");
                nameInput.focus();
                return;
            }

            if (count < 2 || count > MAX_TEAMS) {
                showError("กรุณาเลือกทีม 2–32 ทีม");
                return;
            }

            if (mode() === "GROUP" && count < 4) {
                showError("การแบ่งกลุ่มต้องมีอย่างน้อย 4 ทีม");
                return;
            }

            setupDraw();
            showStep(1);
        } else if (step === 1) {
            if (!validatePlan()) return;

            renderMatchPreview();
            showStep(2);
        }
    });

    back.addEventListener("click", () => {
        if (step > 0) {
            showStep(step - 1);
        }
    });

    // ==========================================
    // 8. Confirm and Submit
    // ==========================================

    form.addEventListener("submit", (event) => {
        if (submitting || step !== 2 || !validatePlan()) {
            event.preventDefault();
            return;
        }

        payload.value = JSON.stringify(plan);

        submitting = true;

        save.disabled = true;
        back.disabled = true;
        cancel.disabled = true;

        save.textContent = "กำลังบันทึก...";
    });

    // ยกเลิก Wizard โดยไม่บันทึกข้อมูล

    form.closest("dialog")?.addEventListener("close", () => {
        if (submitting) return;

        form.reset();

        plan = [];
        signature = "";

        teams.forEach((team) => {
            team.disabled = false;
        });

        updateTeams();
        showStep(0);
    });

    window.addEventListener("pageshow", (event) => {
        if (event.persisted) {
            window.location.reload();
        }
    });

    updateTeams();
    showStep(0);

    next.disabled = false;
})();
