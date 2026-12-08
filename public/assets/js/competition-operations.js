(() => {
    "use strict";
    const dialog = document.querySelector("#match-operations");
    if (!dialog) return;

    function validateDateBounds(field) {
        field.setCustomValidity("");
        if (field.validity.rangeUnderflow) {
            field.setCustomValidity(`เลือกวันที่ตั้งแต่ ${field.min} เป็นต้นไป`);
        } else if (field.validity.rangeOverflow) {
            field.setCustomValidity(`เลือกวันที่ไม่เกิน ${field.max}`);
        }
    }

    async function post(form, body) {
        body.set("csrf_token", form.elements.csrf_token.value);
        const response = await fetch(form.getAttribute("action"), {method: "POST", body});
        const isJson = response.headers.get("content-type")?.includes("application/json");
        const result = isJson ? await response.json() : {};
        if (!response.ok || response.redirected || !isJson) {
            throw new Error(result.error || "ดำเนินการไม่สำเร็จ กรุณาโหลดหน้าใหม่แล้วลองอีกครั้ง");
        }
        return result;
    }

    function showMessage(element, message) {
        element.textContent = message;
        element.hidden = message === "";
    }

    function scheduleTimeLabel(value) {
        const [date, time] = value.split("T");
        const clock = time.replace(/[+-]\d{2}:\d{2}$/, "").replace(/\.0+$/, "").replace(/^([0-9:]{5}):00$/, "$1");
        return `${date} ${clock}`;
    }

    const scheduleForm = dialog.querySelector("[data-match-schedule-form]");
    const scheduleDate = scheduleForm.elements.schedule_date;
    const scheduleTime = scheduleForm.elements.schedule_time;
    const duration = scheduleForm.elements.duration;
    const venue = scheduleForm.elements.venue_id;
    const endOutput = scheduleForm.querySelector("[data-schedule-end]");
    const schedulePreview = scheduleForm.querySelector("[data-schedule-preview]");
    const scheduleSave = scheduleForm.querySelector("[data-schedule-save]");
    const scheduleReview = scheduleForm.querySelector("[data-schedule-review]");
    const scheduleError = scheduleForm.querySelector("[data-schedule-error]");
    const localClock = new Intl.DateTimeFormat("en-GB", {
        timeZone: scheduleForm.dataset.timezone, year: "numeric", month: "2-digit", day: "2-digit",
        hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23", timeZoneName: "longOffset",
    });
    let currentMatch = null;
    let scheduleToken = null;
    let scheduleSnapshot = "";
    let checkingSchedule = false;

    function clockParts(instant) {
        return Object.fromEntries(localClock.formatToParts(instant).map(part => [part.type, part.value]));
    }

    function wallTime(parts) {
        return `${parts.year}-${parts.month}-${parts.day}T${parts.hour}:${parts.minute}`;
    }

    function localStartInstant(wall) {
        if (currentMatch?.start === wall && currentMatch.startUtc) return Date.parse(currentMatch.startUtc);
        const timestamp = Date.parse(`${wall}Z`);
        if (!Number.isFinite(timestamp)) return NaN;
        const samples = [timestamp - 172800000, timestamp, timestamp + 172800000];
        const offsets = new Set(samples.map(instant => clockParts(instant).timeZoneName));
        const candidates = [...offsets].map(offset => {
            if (offset === "GMT") return timestamp;
            const [hours, minutes, seconds = 0] = offset.slice(4).split(":").map(Number);
            const offsetMillis = (hours * 3600 + minutes * 60 + seconds) * 1000;
            return timestamp - (offset.startsWith("GMT-") ? -offsetMillis : offsetMillis);
        }).filter(instant => {
            if (!Number.isFinite(instant)) return false;
            const parts = clockParts(instant);
            return wallTime(parts) === wall && parts.second === "00";
        });
        return candidates.length === 1 ? candidates[0] : NaN;
    }

    function resetScheduleReview() {
        scheduleToken = null;
        scheduleSnapshot = "";
        scheduleSave.disabled = true;
        scheduleReview.hidden = true;
        showMessage(scheduleError, "");
    }

    function updateScheduleEnd() {
        validateDateBounds(scheduleDate);
        if (!scheduleDate.validity.valid || !scheduleTime.validity.valid || !duration.validity.valid) {
            endOutput.textContent = "—";
            return;
        }
        const start = localStartInstant(`${scheduleDate.value}T${scheduleTime.value}`);
        const durationMicros = duration.value === "" ? currentMatch?.durationMicros : Number(duration.value) * 60000000;
        if (!Number.isFinite(start) || !durationMicros) {
            endOutput.textContent = Number.isFinite(start) ? "—" : "กรุณาตรวจสอบเวลาเริ่ม";
            return;
        }
        const end = clockParts(start + durationMicros / 1000);
        endOutput.textContent = wallTime(end).replace("T", " ") + (end.second === "00" ? "" : `:${end.second}`);
    }

    function schedulePayload() {
        const fields = new FormData(scheduleForm);
        fields.delete("csrf_token");
        fields.delete("action");
        return JSON.stringify(Object.fromEntries(fields));
    }

    function reviewLabel(summary) {
        const minutes = new Intl.NumberFormat("th-TH", {maximumFractionDigits: 6}).format(summary.duration_micros / 60000000);
        return `${scheduleTimeLabel(summary.start)} ถึง ${scheduleTimeLabel(summary.end)} · ${minutes} นาที · ${summary.venue}`;
    }

    function onScheduleChange() {
        resetScheduleReview();
        updateScheduleEnd();
    }

    scheduleDate.addEventListener("invalid", () => validateDateBounds(scheduleDate));
    scheduleForm.addEventListener("input", onScheduleChange);
    scheduleForm.addEventListener("change", onScheduleChange);
    scheduleForm.addEventListener("submit", async event => {
        event.preventDefault();
        if (checkingSchedule) return;
        resetScheduleReview();
        const snapshot = schedulePayload();
        checkingSchedule = schedulePreview.disabled = true;
        try {
            const result = await post(scheduleForm, new URLSearchParams({
                action: "preview_match_schedule", schedule_json: snapshot,
            }));
            if (!dialog.open || snapshot !== schedulePayload()) return;
            const {before, after} = result.schedule;
            scheduleForm.querySelector("[data-schedule-before]").textContent = before ? `ตารางเดิม ${reviewLabel(before)}` : "ยังไม่มีตารางเดิม";
            scheduleForm.querySelector("[data-schedule-after]").textContent = `ตารางใหม่ ${reviewLabel(after)}`;
            scheduleReview.hidden = false;
            scheduleToken = result.token;
            scheduleSnapshot = snapshot;
        } catch (exception) {
            if (snapshot === schedulePayload()) showMessage(scheduleError, exception.message);
        } finally {
            checkingSchedule = schedulePreview.disabled = false;
            scheduleSave.disabled = !scheduleToken;
        }
    });
    scheduleSave.addEventListener("click", async () => {
        if (checkingSchedule || !scheduleToken || scheduleSnapshot !== schedulePayload()) return;
        const body = new URLSearchParams({
            action: "save_match_schedule", schedule_json: scheduleSnapshot, preview_token: scheduleToken,
        });
        scheduleSave.disabled = checkingSchedule = schedulePreview.disabled = true;
        try {
            const result = await post(scheduleForm, body);
            window.location.assign(result.redirect);
        } catch (exception) {
            resetScheduleReview();
            showMessage(scheduleError, exception.message);
            checkingSchedule = schedulePreview.disabled = false;
        }
    });

    const venueDialog = document.querySelector("#venue-create");
    if (venueDialog) {
        const form = venueDialog.querySelector("[data-create-schedule-venue]");
        const error = form.querySelector("[data-venue-error]");
        const submit = form.querySelector('[type="submit"]');
        let returnTo = null;

        document.querySelectorAll("[data-add-schedule-venue]").forEach(button => {
            button.addEventListener("click", () => {
                returnTo = button.closest("dialog");
                form.reset();
                showMessage(error, "");
            });
        });
        venueDialog.addEventListener("close", () => {
            if (returnTo && !document.querySelector("dialog[open]")) {
                returnTo.showModal();
                returnTo.querySelector("[data-schedule-venue]").focus();
            }
            returnTo = null;
        });
        form.addEventListener("submit", async event => {
            event.preventDefault();
            if (submit.disabled) return;
            submit.disabled = true;
            showMessage(error, "");
            const origin = returnTo;
            try {
                const {id, name} = await post(form, new URLSearchParams({
                    action: "create_schedule_venue",
                    name: form.elements.namedItem("name").value,
                }));
                document.querySelectorAll("[data-schedule-venue]").forEach(select => {
                    select.options[0].textContent = "เลือกสนาม";
                    select.add(new Option(name, id));
                    if (origin?.contains(select)) {
                        select.value = id;
                        select.dispatchEvent(new Event("change", {bubbles: true}));
                    }
                });
                document.querySelectorAll("[data-venue-empty]").forEach(element => { element.hidden = true; });
                showMessage(document.querySelector("[data-venue-notice]"), `เพิ่มสนาม ${name} แล้ว`);
                if (venueDialog.open) venueDialog.close();
            } catch (exception) {
                showMessage(error, exception.message);
            } finally {
                submit.disabled = false;
            }
        });
    }

    const batchForm = document.querySelector("[data-match-batch-form]");
    const batchDate = batchForm?.querySelector('[name="schedule_date"]');
    for (const event of ["input", "invalid"]) {
        batchDate?.addEventListener(event, () => validateDateBounds(batchDate));
    }
    const choices = [...document.querySelectorAll("[data-batch-match]")];
    if (batchForm && choices.length) {
        const batchDialog = batchForm.closest("dialog");
        const toolbar = document.querySelector("[data-batch-toolbar]");
        const toggleAll = document.querySelector("[data-batch-all]");
        const count = toolbar.querySelector("[data-batch-count]");
        const actions = [...toolbar.querySelectorAll("[data-batch-open]")];
        const review = batchForm.querySelector("[data-batch-review]");
        const results = review.querySelector("[data-batch-results]");
        const reviewSummary = review.querySelector("[data-batch-review-summary]");
        const summary = batchForm.querySelector("[data-batch-summary]");
        const error = batchForm.querySelector("[data-batch-error]");
        const preview = batchForm.querySelector("[data-batch-preview]");
        const save = batchForm.querySelector("[data-batch-save]");
        const limit = Number(batchForm.dataset.batchLimit);
        let mode = "";
        let token = null;
        let reviewedPayload = "";
        let busy = false;

        const selected = () => choices.filter(choice => choice.checked);
        function resetReview() {
            token = null;
            reviewedPayload = "";
            save.disabled = true;
            review.hidden = true;
            showMessage(error, "");
        }

        function refreshSelection() {
            const picks = selected();
            count.textContent = picks.length > limit ? `เลือกได้สูงสุด ${limit} แมตช์ต่อครั้ง` : `เลือก ${picks.length} แมตช์`;
            toggleAll.checked = picks.length === choices.length;
            toggleAll.indeterminate = picks.length > 0 && !toggleAll.checked;
            for (const button of actions) {
                const includesScheduled = button.dataset.batchOpen === "schedule"
                    && picks.some(choice => choice.dataset.schedulable !== "1");
                button.disabled = !picks.length || picks.length > limit || includesScheduled;
                button.title = includesScheduled ? "เลือกเฉพาะแมตช์ที่ยังไม่มีตาราง" : "";
            }
        }

        function payload() {
            const fields = new FormData(batchForm);
            fields.delete("csrf_token");
            const matches = selected().map(choice => ({id: choice.value, version: choice.dataset.version}));
            return JSON.stringify({mode, matches, ...Object.fromEntries(fields)});
        }

        toolbar.hidden = false;
        toggleAll.hidden = false;
        for (const choice of choices) {
            choice.hidden = false;
            choice.addEventListener("change", refreshSelection);
        }
        toggleAll.addEventListener("change", () => {
            for (const choice of choices) choice.checked = toggleAll.checked;
            refreshSelection();
        });
        for (const button of actions) {
            button.addEventListener("click", () => {
                mode = button.dataset.batchOpen;
                for (const fields of batchForm.querySelectorAll("[data-batch-fields]")) {
                    fields.hidden = fields.disabled = fields.dataset.batchFields !== mode;
                }
                summary.textContent = mode === "schedule"
                    ? `จัดตาราง ${selected().length} แมตช์ตามลำดับที่แสดงในตาราง`
                    : `เพิ่มการมอบหมายให้ ${selected().length} แมตช์`;
                resetReview();
            });
        }
        refreshSelection();
        batchForm.addEventListener("input", resetReview);
        batchForm.addEventListener("change", resetReview);
        batchForm.addEventListener("submit", async event => {
            event.preventDefault();
            if (busy) return;
            resetReview();
            const batch = payload();
            const labels = new Map(selected().map(choice => [choice.value, choice.dataset.matchLabel]));
            busy = preview.disabled = true;
            try {
                const result = await post(batchForm, new URLSearchParams({action: "preview_match_batch", batch_json: batch}));
                if (!batchDialog.open || payload() !== batch) return;
                token = result.token;
                reviewedPayload = batch;
                results.replaceChildren();
                for (const row of result.rows) {
                    const item = document.createElement("li");
                    item.className = "space-y-1 px-3 py-2";
                    const label = document.createElement("p");
                    label.className = "font-medium";
                    label.textContent = labels.get(row.id);
                    item.append(label);
                    if (row.start) {
                        const time = document.createElement("p");
                        time.textContent = `${scheduleTimeLabel(row.start)} ถึง ${scheduleTimeLabel(row.end)}`;
                        item.append(time);
                    }
                    const status = document.createElement("p");
                    status.className = row.error ? "text-danger" : "text-success";
                    status.textContent = row.error || "ผ่านการตรวจ";
                    item.append(status);
                    results.append(item);
                }
                reviewSummary.textContent = token ? "ทุกแมตช์ผ่านการตรวจ พร้อมยืนยัน" : "แก้ไขรายการที่แจ้งก่อนตรวจอีกครั้ง";
                review.hidden = false;
            } catch (exception) {
                showMessage(error, exception.message);
            } finally {
                busy = preview.disabled = false;
                save.disabled = !token;
            }
        });
        save.addEventListener("click", async () => {
            if (busy || !token || reviewedPayload !== payload()) return;
            const body = new URLSearchParams({
                action: "save_match_batch", batch_json: reviewedPayload, preview_token: token,
            });
            resetReview();
            busy = preview.disabled = true;
            try {
                const result = await post(batchForm, body);
                window.location.assign(result.redirect);
            } catch (exception) {
                showMessage(error, exception.message);
                busy = preview.disabled = false;
            }
        });
    }

    const duties = {MANAGER: "ผู้จัดการ", REFEREE: "กรรมการ", SCORER: "ผู้บันทึกคะแนน", REVIEWER: "ผู้ตรวจสอบ", PR: "ประชาสัมพันธ์"};
    document.querySelectorAll("[data-match-operations]").forEach(button => {
        button.addEventListener("click", () => {
            const match = JSON.parse(button.dataset.matchOperations);
            dialog.querySelectorAll("form").forEach(form => form.reset());
            currentMatch = match;
            dialog.querySelectorAll('[name="match_id"]').forEach(input => { input.value = match.id; });
            dialog.querySelectorAll('[name="expected_version"]').forEach(input => { input.value = match.version; });
            venue.value = match.venue;
            const alreadyScheduled = match.durationMicros > 0;
            if (match.start) {
                [scheduleDate.value, scheduleTime.value] = match.start.split("T");
            }
            if (alreadyScheduled) {
                duration.value = match.durationMicros % 60000000 === 0 && match.durationMicros <= 1440 * 60000000
                    ? String(match.durationMicros / 60000000) : "";
            }
            duration.required = !alreadyScheduled;
            duration.placeholder = alreadyScheduled ? "ใช้ระยะเวลาเดิม" : "ระบุนาที";
            scheduleSave.textContent = alreadyScheduled ? "ยืนยันเลื่อนการแข่งขัน" : "ยืนยันบันทึกตาราง";
            onScheduleChange();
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
