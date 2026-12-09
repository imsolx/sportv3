"use strict";

(() => {
    const form = document.querySelector("[data-banner-form]");
    if (!form) return;

    const dialog = form.closest("dialog");
    const heading = dialog.querySelector("h2");
    const input = form.elements.namedItem("image");
    const preview = form.querySelector("[data-banner-preview]");
    const imageConfirmation = document.getElementById("banner-image-confirm");
    const acknowledged = form.elements.namedItem("image_acknowledged");
    let selectedImage = null;
    let originalImage = "";
    let checkedFile = null;
    let pendingFile = null;
    let checking = false;

    function showPreview(source) {
        if (source) {
            preview.src = source;
        } else {
            preview.removeAttribute("src");
        }
        preview.hidden = !source;
    }

    function releasePreview() {
        if (selectedImage) URL.revokeObjectURL(selectedImage);
        selectedImage = null;
    }

    function populate(values) {
        form.reset();
        acknowledged.value = "0";
        input.required = values.action === "create";
        heading.textContent = input.required ? "เพิ่มแบนเนอร์" : "แก้ไขแบนเนอร์";
        for (const [name, value] of Object.entries(values)) {
            form.elements.namedItem(name).value = value;
        }
        originalImage = values.banner_id
            ? `system-banner-preview.php?id=${encodeURIComponent(values.banner_id)}&v=${encodeURIComponent(values.revision)}`
            : "";
        showPreview(originalImage);
    }

    document.querySelectorAll("[data-banner-editor]").forEach(button => {
        button.addEventListener("click", () => {
            const error = form.querySelector("[data-banner-form-error]");
            if (error) error.hidden = true;
            populate(JSON.parse(button.dataset.bannerValues));
        });
    });

    input.addEventListener("change", () => {
        acknowledged.value = "0";
        checkedFile = null;
        releasePreview();
        const file = input.files[0];
        if (file && ["image/jpeg", "image/png", "image/webp"].includes(file.type)) {
            selectedImage = URL.createObjectURL(file);
        }
        showPreview(selectedImage || originalImage);
    });

    form.addEventListener("submit", async (event) => {
        const file = input.files[0];
        if (!file || file === checkedFile) return;

        event.preventDefault();
        if (checking || imageConfirmation.open) return;
        checking = true;

        let needsConfirmation = false;
        try {
            const bitmap = await createImageBitmap(file, { imageOrientation: "none" });
            needsConfirmation = bitmap.width !== Number(form.dataset.imageWidth)
                || bitmap.height !== Number(form.dataset.imageHeight);
            bitmap.close();
        } catch {
            // The server validates files that the browser cannot decode.
        } finally {
            checking = false;
        }

        if (!dialog.open || input.files[0] !== file) return;
        if (needsConfirmation) {
            pendingFile = file;
            imageConfirmation.showModal();
            return;
        }

        checkedFile = file;
        form.requestSubmit();
    });

    imageConfirmation.querySelector("[data-banner-confirm-image]").addEventListener("click", () => {
        if (!pendingFile || pendingFile !== input.files[0]) {
            imageConfirmation.close();
            return;
        }
        acknowledged.value = "1";
        checkedFile = pendingFile;
        imageConfirmation.close();
        form.requestSubmit();
    });
    imageConfirmation.addEventListener("close", () => {
        pendingFile = null;
    });

    dialog.addEventListener("close", () => {
        checkedFile = null;
        releasePreview();
        showPreview("");
    });

    document.querySelectorAll("[data-banner-image]").forEach(image => {
        image.addEventListener("error", () => { image.hidden = true; });
        if (image.complete && image.hasAttribute("src") && !image.naturalWidth) image.hidden = true;
    });

    document.querySelectorAll("[data-banner-menu]").forEach(menu => {
        document.addEventListener("click", event => {
            if (!menu.contains(event.target) && !event.target.closest("dialog")) menu.open = false;
        });
        menu.addEventListener("keydown", event => {
            if (event.key !== "Escape" || !menu.open) return;
            menu.open = false;
            menu.querySelector("summary").focus();
        });
    });

    if (form.dataset.bannerRetry) {
        populate(JSON.parse(form.dataset.bannerRetry));
        dialog.showModal();
    }
})();
