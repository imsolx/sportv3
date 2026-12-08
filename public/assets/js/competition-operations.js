(() => {
    "use strict";
    const onlyDraft = document.querySelector("[data-unscheduled-only]");
    onlyDraft?.addEventListener("change", () => {
        document.querySelectorAll("[data-competition-match]").forEach(row => {
            row.hidden = onlyDraft.checked && row.dataset.competitionMatch !== "DRAFT";
        });
    });

    const dialog = document.querySelector("#match-operations");
    if (!dialog) return;
    const duties = {MANAGER: "ผู้จัดการ", REFEREE: "กรรมการ", SCORER: "ผู้บันทึกคะแนน", REVIEWER: "ผู้ตรวจสอบ", PR: "ประชาสัมพันธ์"};
    document.querySelectorAll("[data-match-operations]").forEach(button => {
        button.addEventListener("click", () => {
            const match = JSON.parse(button.dataset.matchOperations);
            dialog.querySelectorAll("form").forEach(form => form.reset());
            dialog.querySelectorAll('[name="match_id"]').forEach(input => { input.value = match.id; });
            dialog.querySelectorAll('[name="expected_version"]').forEach(input => { input.value = match.version; });
            for (const [name, value] of Object.entries({venue_id: match.venue, starts_at: match.start, ends_at: match.end})) {
                const input = dialog.querySelector(`[name="${name}"]`);
                if (input) input.value = value;
            }
            dialog.querySelector("[data-match-title]").textContent = match.title;
            dialog.querySelector("[data-match-pending]").hidden = !match.pending;
            dialog.querySelector("[data-unschedule]").hidden = !match.start;
            dialog.querySelector("[data-remove-official]").hidden = match.staff.length === 0;

            const options = match.staff.map(person => ({
                name: `${person.display_name} · ${duties[person.duty] ?? person.duty}`,
                value: `${person.staff_id}:${person.duty}`,
            }));
            const list = dialog.querySelector("[data-assigned-officials]");
            list.replaceChildren();
            (options.length ? options.map(option => option.name) : ["ยังไม่มีการมอบหมาย"]).forEach(name => {
                const item = document.createElement("li");
                item.textContent = name;
                list.append(item);
            });
            dialog.querySelectorAll('[name="old_official"]').forEach(select => {
                const removing = select.closest("[data-remove-official]") !== null;
                select.replaceChildren(new Option(removing ? "เลือกการมอบหมาย" : "เพิ่มการมอบหมายใหม่", ""));
                options.forEach(option => select.append(new Option(option.name, option.value)));
            });
        });
    });
})();
