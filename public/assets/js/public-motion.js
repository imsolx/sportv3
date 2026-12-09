/**
 * หน้าที่: Scroll Reveal / Stagger เฉพาะ Public Layout
 * ไม่ควบคุม wheel, touch, scroll position หรือการเปลี่ยน URL
 */
(() => {
    "use strict";

    const root = document.querySelector(".public-layout");

    if (!root || !("IntersectionObserver" in window) || !window.matchMedia) return;

    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");

    if (reducedMotion.matches) return;

    // ไม่ทำ animation กับ parent และ child พร้อมกัน
    const targets = [...root.querySelectorAll("[data-reveal]")].filter(
        (element) => !element.parentElement?.closest("[data-reveal]"),
    );

    if (!targets.length) return;

    let observer;

    const pending = "is-reveal-pending";
    const visible = "is-reveal-visible";

    const reveal = (element, animate = true) => {
        observer?.unobserve(element);

        element.classList.remove(pending);

        if (animate && !reducedMotion.matches) {
            element.classList.add(visible);
        } else {
            element.classList.remove(visible);
        }
    };

    const showAll = () => {
        observer?.disconnect();

        targets.forEach((element) => reveal(element, false));
    };

    // ตรวจจับเนื้อหาที่เลื่อนเข้าสู่หน้าจอ
    try {
        observer = new IntersectionObserver(
            (entries) => {
                entries.forEach((entry) => {
                    if (entry.isIntersecting) {
                        reveal(entry.target);
                    }
                });
            },
            {
                threshold: 0,
            },
        );

        targets.forEach((element) => {
            const delay = Number(element.dataset.revealDelay || 0);

            const clamped = Number.isFinite(delay) ? Math.min(240, Math.max(0, delay)) : 0;

            element.style.setProperty("--public-reveal-delay", `${clamped}ms`);

            observer.observe(element);

            // ไม่ซ่อนองค์ประกอบที่กำลัง Focus
            // หรือเป็นเป้าหมายของ Fragment URL
            if (
                element.contains(document.activeElement) ||
                element.matches(":target") ||
                element.querySelector(":target")
            ) {
                reveal(element, false);
            } else {
                element.classList.add(pending);
            }
        });
    } catch (error) {
        showAll();
        return;
    }

    // รองรับ Keyboard Navigation
    root.addEventListener("focusin", (event) => {
        const element = targets.find((item) => item.contains(event.target));

        if (element) {
            reveal(element, false);
        }
    });

    // รองรับการเข้าถึงเนื้อหาผ่าน Fragment URL
    window.addEventListener("hashchange", () => {
        targets.forEach((element) => {
            if (element.matches(":target") || element.querySelector(":target")) {
                reveal(element, false);
            }
        });
    });

    // ยกเลิก Animation เมื่อเปิด Reduce Motion
    const onMotionChange = (event) => {
        if (event.matches) {
            showAll();
        }
    };

    if (reducedMotion.addEventListener) {
        reducedMotion.addEventListener("change", onMotionChange);
    } else if (reducedMotion.addListener) {
        reducedMotion.addListener(onMotionChange);
    }
})();
