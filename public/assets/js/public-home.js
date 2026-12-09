/**
 * SPORT V3 — Public Featured Slideshow
 *
 * - Auto Play
 * - Previous / Next
 * - Dot Indicators
 * - Pause on Hover / Focus
 * - Reduced Motion
 * - Image Error Fallback
 */

(() => {
    "use strict";

    const root = document.querySelector(".public-layout [data-featured-carousel]");

    if (!root) return;

    const slides = [...root.querySelectorAll("[data-featured-slide]")];

    const dots = [...root.querySelectorAll("[data-featured-dot]")];

    const images = root.querySelectorAll("[data-featured-image]");

    // แสดง Fallback หากรูปโหลดไม่ได้
    images.forEach((image) => {
        const fallback = () => {
            image.hidden = true;
        };

        image.addEventListener("error", fallback);

        if (image.complete && image.naturalWidth === 0) {
            fallback();
        }
    });

    const total = slides.length;

    // มีภาพเดียว ไม่จำเป็นต้องเปิด Carousel
    if (total < 2) return;

    const arrows = root.querySelector("[data-featured-arrows]");

    const controls = root.querySelector("[data-featured-controls]");

    const prevButton = root.querySelector("[data-featured-prev]");

    const nextButton = root.querySelector("[data-featured-next]");

    const playback = root.querySelector("[data-featured-playback]");

    const status = root.querySelector("[data-featured-status]");

    if (!arrows || !controls || !prevButton || !nextButton || !playback || dots.length !== total) {
        return;
    }

    const motion = window.matchMedia("(prefers-reduced-motion: reduce)");

    const interval = 5000;

    let current = 0;
    let timer = null;
    let manuallyPaused = false;
    let hovering = root.matches(":hover");

    const wrap = (index) => (index + total) % total;

    // ==========================================
    // 1. Render Slide Position
    // ==========================================

    const render = (announce = false) => {
        const previous = wrap(current - 1);
        const next = wrap(current + 1);

        slides.forEach((slide, index) => {
            const active = index === current;

            let position = "hidden";

            if (active) {
                position = "active";
            } else if (index === next) {
                position = "next";
            } else if (index === previous) {
                position = "prev";
            }

            slide.dataset.position = position;

            // ไม่ให้ Tab เข้าไปยัง Slide ที่ไม่ใช้งาน
            slide.inert = !active;

            if (active) {
                slide.removeAttribute("aria-hidden");
            } else {
                slide.setAttribute("aria-hidden", "true");
            }

            slide.querySelectorAll("a").forEach((link) => {
                if (active) {
                    link.removeAttribute("tabindex");
                } else {
                    link.setAttribute("tabindex", "-1");
                }
            });
        });

        dots.forEach((dot, index) => {
            if (index === current) {
                dot.setAttribute("aria-current", "true");
            } else {
                dot.removeAttribute("aria-current");
            }
        });

        // แจ้ง Screen Reader เฉพาะเมื่อผู้ใช้เปลี่ยน Slide เอง
        if (announce && status) {
            status.textContent = `สไลด์ที่ ${current + 1} จาก ${total}`;
        }
    };

    // ==========================================
    // 2. Auto Play Timer
    // ==========================================

    const stopTimer = () => {
        if (timer !== null) {
            window.clearTimeout(timer);

            timer = null;
        }
    };

    const canPlay = () => {
        return (
            !manuallyPaused &&
            !motion.matches &&
            !hovering &&
            !document.hidden &&
            !root.contains(document.activeElement)
        );
    };

    const schedule = () => {
        stopTimer();

        if (!canPlay()) return;

        timer = window.setTimeout(() => {
            if (!canPlay()) return;

            current = wrap(current + 1);

            render();

            schedule();
        }, interval);
    };

    const goTo = (index) => {
        current = wrap(index);

        render(true);

        schedule();
    };

    // ==========================================
    // 3. Playback Button
    // ==========================================

    const updatePlayback = () => {
        const icon = playback.querySelector("span");

        playback.hidden = motion.matches;

        playback.setAttribute("aria-label", manuallyPaused ? "เล่นสไลด์อัตโนมัติ" : "หยุดการเปลี่ยนสไลด์อัตโนมัติ");

        if (icon) {
            icon.textContent = manuallyPaused ? "▶" : "Ⅱ";
        }
    };

    playback.addEventListener("click", () => {
        manuallyPaused = !manuallyPaused;

        updatePlayback();

        schedule();
    });

    // ==========================================
    // 4. Navigation Controls
    // ==========================================

    prevButton.addEventListener("click", () => {
        goTo(current - 1);
    });

    nextButton.addEventListener("click", () => {
        goTo(current + 1);
    });

    dots.forEach((dot, index) => {
        dot.addEventListener("click", () => {
            goTo(index);
        });
    });

    // ==========================================
    // 5. Pause Conditions
    // ==========================================

    root.addEventListener("mouseenter", () => {
        hovering = true;

        stopTimer();
    });

    root.addEventListener("mouseleave", () => {
        hovering = false;

        schedule();
    });

    root.addEventListener("focusin", stopTimer);

    root.addEventListener("focusout", () => {
        window.setTimeout(schedule, 0);
    });

    document.addEventListener("visibilitychange", schedule);

    const onMotionChange = () => {
        updatePlayback();

        schedule();
    };

    if (motion.addEventListener) {
        motion.addEventListener("change", onMotionChange);
    } else if (motion.addListener) {
        motion.addListener(onMotionChange);
    }

    // ==========================================
    // 6. Initialize Carousel
    // ==========================================

    render();

    root.classList.add("is-enhanced");

    arrows.hidden = false;

    controls.hidden = false;

    updatePlayback();

    schedule();
})();
