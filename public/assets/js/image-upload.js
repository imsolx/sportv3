/**
 * Image Upload Component
 *
 * หน้าที่:
 * - ตรวจสอบไฟล์และความละเอียดของรูปภาพ
 * - แสดงรูปเดิมและรูปใหม่ใน Preview เดียวกัน
 * - รองรับ Create Mode และ Edit Mode
 * - เปลี่ยนรูป นำรูปออก และคืนค่าเดิม
 * - จัดการ Object URL และ Image Confirmation
 */

(() => {
    "use strict";

    // 1. Image Standards

    const RULES = {
        logo: {
            width: 512,
            height: 512,
            maxBytes: 2 * 1024 * 1024,
            maxPixels: 4_000_000,
            maxDimension: 4096,
        },

        cover: {
            width: 1600,
            height: 900,
            maxBytes: 5 * 1024 * 1024,
            maxPixels: 12_000_000,
            maxDimension: 4096,
        },
    };

    const ALLOWED_TYPES = ["image/jpeg", "image/png", "image/webp"];

    // 2. File Validation

    function validateFile(file, rule) {
        if (!file || !rule) {
            return {
                state: "error",
                message: "ข้อมูลไฟล์ไม่ถูกต้อง",
            };
        }

        const type = (file.type || "").toLowerCase();

        const validType = type ? ALLOWED_TYPES.includes(type) : /\.(jpe?g|png|webp)$/i.test(file.name);

        if (!validType) {
            return {
                state: "error",
                message: "รองรับเฉพาะ JPG, PNG และ WebP",
            };
        }

        if (!Number.isSafeInteger(file.size) || file.size <= 0) {
            return {
                state: "error",
                message: "ไฟล์รูปภาพไม่มีข้อมูล",
            };
        }

        if (file.size > rule.maxBytes) {
            return {
                state: "error",
                message: `ขนาดไฟล์ต้องไม่เกิน ${formatBytes(rule.maxBytes)}`,
            };
        }

        return {
            state: "ready",
            message: "",
        };
    }

    // 3. Image Dimension Validation

    function validateDimensions(width, height, rule) {
        if (!rule || !Number.isInteger(width) || !Number.isInteger(height) || width <= 0 || height <= 0) {
            return {
                state: "error",
                message: "ไม่สามารถอ่านขนาดรูปภาพได้",
            };
        }

        if (width > rule.maxDimension || height > rule.maxDimension || width * height > rule.maxPixels) {
            return {
                state: "error",
                message: "ความละเอียดของรูปภาพสูงเกินกำหนด",
            };
        }

        const expected = `${rule.width} × ${rule.height} px`;

        const sameRatio = width * rule.height === height * rule.width;

        if (!sameRatio) {
            return {
                state: "warning",
                message: `สัดส่วนภาพไม่ตรงตามที่แนะนำ (${expected}) ` + "รูปภาพอาจถูกตัดบางส่วน",
            };
        }

        if (width < rule.width || height < rule.height) {
            return {
                state: "warning",
                message: `ความละเอียดต่ำกว่าที่แนะนำ (${expected}) ` + "รูปภาพอาจไม่คมชัด",
            };
        }

        if (width !== rule.width || height !== rule.height) {
            return {
                state: "warning",
                message: `ขนาดภาพไม่ตรงตามที่แนะนำ (${expected})`,
            };
        }

        return {
            state: "ready",
            message: "รูปภาพตรงตามมาตรฐาน",
        };
    }

    // 4. File Size Formatter

    function formatBytes(bytes) {
        if (bytes >= 1024 * 1024) {
            return Number((bytes / (1024 * 1024)).toFixed(2)) + " MiB";
        }

        if (bytes >= 1024) {
            return Number((bytes / 1024).toFixed(1)) + " KiB";
        }

        return `${bytes} B`;
    }

    // 5. Read Actual Image Dimensions

    function readDimensions(url) {
        return new Promise((resolve, reject) => {
            const image = new Image();

            image.onload = () =>
                resolve({
                    width: image.naturalWidth,
                    height: image.naturalHeight,
                });

            image.onerror = () => reject(new Error("Unable to decode image."));

            image.src = url;
        });
    }

    // 6. Initialize Component

    function initializeComponent(root) {
        if (root.dataset.imageInitialized === "1") {
            return;
        }

        const kind = root.dataset.imageKind;

        const rule = RULES[kind];

        const mode = root.dataset.imageMode || "create";

        const originalSrc = root.dataset.imageCurrentSrc || "";

        const hasOriginal = mode === "edit" && root.dataset.imageHasCurrent === "1" && originalSrc !== "";

        // Existing Component Elements

        const input = root.querySelector("[data-image-input]");

        const preview = root.querySelector("[data-image-preview]");

        const placeholder = root.querySelector("[data-image-placeholder]");

        const details = root.querySelector("[data-image-details]");

        const message = root.querySelector("[data-image-message]");

        const confirmation = root.querySelector("[data-image-confirmation]");

        const acknowledgement = root.querySelector("[data-image-acknowledgement]");

        const legacyRemove = root.querySelector("[data-image-remove]");

        // Single Preview Controls

        const actions = root.querySelector("[data-image-actions]");

        const pickButton = root.querySelector("[data-image-pick]");

        const pickLabel = root.querySelector("[data-image-pick-label]");

        const removeButton = root.querySelector("[data-image-remove-current]");

        const restoreButton = root.querySelector("[data-image-restore]");

        const removeField = root.querySelector("[data-image-remove-current-field]");

        if (!rule || !input || !preview || !placeholder || !details || !message || !confirmation || !acknowledgement) {
            return;
        }

        root.dataset.imageInitialized = "1";

        // รองรับ Component รุ่นเดิม
        const enhanced = Boolean(
            actions && pickButton && pickLabel && removeButton && restoreButton && (mode !== "edit" || removeField),
        );

        let action = "keep";

        let state = "empty";

        let objectUrl = null;

        let revision = 0;

        // 7. Preview Management

        function showPlaceholder() {
            preview.hidden = true;

            preview.removeAttribute("src");

            placeholder.hidden = false;
        }

        function showImage(src) {
            if (!src) {
                showPlaceholder();
                return;
            }

            preview.src = src;

            preview.hidden = false;

            placeholder.hidden = true;
        }

        function showOriginal() {
            if (hasOriginal) {
                showImage(originalSrc);
            } else {
                showPlaceholder();
            }
        }

        function releasePreview() {
            if (objectUrl !== null) {
                URL.revokeObjectURL(objectUrl);

                objectUrl = null;
            }
        }

        preview.addEventListener("error", () => {
            preview.hidden = true;

            placeholder.hidden = false;
        });

        // 8. Form Validation State

        function syncValidity() {
            let error = "";

            if (state === "loading") {
                error = "กำลังตรวจสอบรูปภาพ";
            } else if (state === "error") {
                error = message.textContent || "รูปภาพไม่ถูกต้อง";
            } else if (state === "warning" && !acknowledgement.checked) {
                error = "กรุณายืนยันการใช้รูปภาพ";
            }

            input.setCustomValidity(error);
        }

        function setState(nextState, text = "") {
            state = nextState;

            root.dataset.imageState = nextState;

            message.textContent = text;

            message.hidden = text === "";

            const warning = nextState === "warning";

            confirmation.hidden = !warning;

            acknowledgement.disabled = !warning;

            if (!warning) {
                acknowledgement.checked = false;
            }

            syncValidity();
        }

        // 9. Synchronize Image Actions

        function syncActions() {
            root.dataset.imageAction = action;

            if (removeField) {
                removeField.disabled = !(hasOriginal && action === "remove");
            }

            const hasSelectedFile = Boolean(input.files?.[0]);

            if (legacyRemove) {
                legacyRemove.hidden = enhanced || !hasSelectedFile;
            }

            if (!enhanced) {
                return;
            }

            const hasVisibleImage = action === "replace" || (action === "keep" && hasOriginal);

            pickLabel.textContent = hasVisibleImage ? "เปลี่ยนรูป" : "เลือกรูป";

            removeButton.hidden = !hasVisibleImage;

            restoreButton.hidden = action === "keep";
        }

        // 10. Reset Selection / Restore Original

        function resetSelection(nextAction = "keep") {
            // ยกเลิกผลตรวจสอบไฟล์ที่ยังทำงานอยู่
            revision++;

            releasePreview();

            input.value = "";

            acknowledgement.checked = false;

            details.textContent = "";

            details.hidden = true;

            action = nextAction;

            if (action === "remove") {
                showPlaceholder();
            } else {
                showOriginal();
            }

            setState("empty");

            syncActions();
        }

        // 11. File Selection

        async function handleSelection() {
            const currentRevision = ++revision;

            releasePreview();

            acknowledgement.checked = false;

            const file = input.files?.[0];

            if (!file) {
                resetSelection();

                return;
            }

            // เลือกรูปใหม่แล้วต้องยกเลิกคำสั่ง Remove
            action = "replace";

            showOriginal();

            details.textContent = `${file.name} · ${formatBytes(file.size)}`;

            details.hidden = false;

            setState("loading", "กำลังตรวจสอบรูปภาพ...");

            syncActions();

            const fileResult = validateFile(file, rule);

            if (fileResult.state === "error") {
                setState("error", fileResult.message);

                return;
            }

            try {
                objectUrl = URL.createObjectURL(file);

                const { width, height } = await readDimensions(objectUrl);

                // ป้องกันไฟล์เก่าแสดงทับไฟล์ใหม่
                if (currentRevision !== revision) {
                    return;
                }

                details.textContent = `${file.name} · ${width} × ${height} px` + ` · ${formatBytes(file.size)}`;

                const result = validateDimensions(width, height, rule);

                if (result.state === "error") {
                    releasePreview();

                    showOriginal();

                    setState("error", result.message);

                    return;
                }

                showImage(objectUrl);

                setState(result.state, result.message);
            } catch (error) {
                if (currentRevision !== revision) {
                    return;
                }

                releasePreview();

                showOriginal();

                setState("error", "ไม่สามารถอ่านรูปภาพได้");
            }
        }

        // 12. Event Listeners

        input.addEventListener("change", handleSelection);

        acknowledgement.addEventListener("change", syncValidity);

        if (legacyRemove) {
            legacyRemove.addEventListener("click", () => {
                resetSelection();

                input.focus();
            });
        }

        // 13. Enhanced Image Controls

        if (enhanced) {
            actions.hidden = false;

            // ซ่อน Native Choose File
            // แต่ยังคง Input ไว้สำหรับ Multipart Form
            input.classList.add("sr-only");

            input.tabIndex = -1;

            if (legacyRemove) {
                legacyRemove.hidden = true;
            }

            pickButton.addEventListener("click", () => input.click());

            removeButton.addEventListener("click", () => {
                resetSelection(hasOriginal ? "remove" : "keep");

                pickButton.focus();
            });

            restoreButton.addEventListener("click", () => {
                resetSelection("keep");

                pickButton.focus();
            });

            // ย้าย Focus มายังปุ่มที่ผู้ใช้มองเห็น
            // เมื่อ File Input ไม่ผ่าน Validation
            input.addEventListener("invalid", (event) => {
                event.preventDefault();

                pickButton.focus();
            });
        }

        // 14. Reset Form

        if (input.form) {
            input.form.addEventListener("reset", (event) => {
                setTimeout(() => {
                    if (!event.defaultPrevented) {
                        resetSelection("keep");
                    }
                }, 0);
            });
        }

        // 15. Initial State

        if (input.files?.[0]) {
            handleSelection();
        } else {
            resetSelection("keep");
        }
    }

    // 16. Public Validation API

    globalThis.SportImageUpload = {
        RULES,
        validateFile,
        validateDimensions,
        formatBytes,
        readDimensions,
        initializeComponent,
    };

    // 17. Initialize All Components

    function initializeAll() {
        document.querySelectorAll("[data-image-upload]").forEach(initializeComponent);
    }

    if (typeof document !== "undefined") {
        if (document.readyState === "loading") {
            document.addEventListener("DOMContentLoaded", initializeAll);
        } else {
            initializeAll();
        }
    }
})();
