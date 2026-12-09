/**
 * หน้าที่: ควบคุม Interaction กลางของ Dashboard
 * การทำงาน:
 * - Desktop Collapsible Sidebar
 * - Mobile Navigation Drawer
 * - Account Dropdown
 * - Keyboard Accessibility
 */

(() => {
    "use strict";

    const DESKTOP_MEDIA = "(min-width: 64rem)";

    const SIDEBAR_STORAGE_KEY = "sportv3.dashboard.sidebar.collapsed";

    // ==========================================
    // 1. Desktop Sidebar
    // ==========================================

    function initDesktopSidebar() {
        const sidebar = document.getElementById("dashboard-sidebar");

        const toggle = document.querySelector("[data-sidebar-toggle]");

        if (!sidebar || !toggle) {
            return;
        }

        const desktopMedia = window.matchMedia(DESKTOP_MEDIA);
        const storageKey = sidebar.dataset.sidebarStorageKey || SIDEBAR_STORAGE_KEY;

        let collapsed = false;

        // อ่านสถานะ Sidebar ที่เคยบันทึกไว้
        try {
            collapsed = localStorage.getItem(storageKey) === "true";
        } catch {
            collapsed = false;
        }

        function applyState() {
            const effectiveCollapsed = desktopMedia.matches && collapsed;

            sidebar.dataset.collapsed = String(effectiveCollapsed);

            toggle.setAttribute("aria-expanded", String(!effectiveCollapsed));

            const label = effectiveCollapsed ? "ขยายแถบเมนู" : "ย่อแถบเมนู";

            toggle.setAttribute("aria-label", label);

            toggle.title = label;
        }

        toggle.addEventListener("click", () => {
            if (!desktopMedia.matches) {
                return;
            }

            collapsed = !collapsed;

            try {
                localStorage.setItem(storageKey, String(collapsed));
            } catch {
                // ยังสามารถย่อและขยายได้
                // แม้ Local Storage ไม่พร้อมใช้งาน
            }

            applyState();
        });

        desktopMedia.addEventListener("change", applyState);

        applyState();

        toggle.hidden = false;
    }

    // ==========================================
    // 2. Mobile Navigation Drawer
    // ==========================================

    function initMobileDrawer() {
        const sidebar = document.getElementById("dashboard-sidebar");

        const toggle = document.querySelector("[data-mobile-sidebar-toggle]");

        const closeButton = document.querySelector("[data-mobile-sidebar-close]");

        const backdrop = document.querySelector("[data-mobile-sidebar-backdrop]");

        const heading = document.getElementById("mobile-sidebar-heading");

        const headerRegion = document.getElementById("dashboard-header-region");

        const mainContent = document.getElementById("main-content");

        const skipLink = document.getElementById("dashboard-skip-link");

        const desktopToggle = document.querySelector("[data-sidebar-toggle]");

        // หาก Component ไม่ครบ ให้ใช้ Layout เดิม
        if (!sidebar || !toggle || !closeButton || !backdrop || !heading || !headerRegion || !mainContent) {
            return;
        }

        const desktopMedia = window.matchMedia(DESKTOP_MEDIA);

        let isOpen = false;
        const drawerLabel = toggle.dataset.mobileSidebarLabel || "เมนูโครงการ";

        let previousFocus = null;

        let previousOverflow = "";

        const backgroundElements = [headerRegion, mainContent, skipLink].filter(Boolean);

        const previousInertStates = new Map();

        // --------------------------------------
        // 2.1 Background Interaction
        // --------------------------------------

        function lockBackground() {
            previousOverflow = document.body.style.overflow;

            document.body.style.overflow = "hidden";

            backgroundElements.forEach((element) => {
                previousInertStates.set(element, element.inert);

                element.inert = true;
            });
        }

        function unlockBackground() {
            document.body.style.overflow = previousOverflow;

            previousInertStates.forEach((state, element) => {
                element.inert = state;
            });

            previousInertStates.clear();
        }

        // --------------------------------------
        // 2.2 Focus Management
        // --------------------------------------

        function getFocusableElements() {
            const selector = [
                "a[href]",
                "button:not([disabled])",
                'input:not([disabled]):not([type="hidden"])',
                "select:not([disabled])",
                "textarea:not([disabled])",
                "summary",
                '[tabindex]:not([tabindex="-1"])',
            ].join(",");

            return Array.from(sidebar.querySelectorAll(selector)).filter((element) => {
                return (
                    element.tabIndex >= 0 &&
                    element.getAttribute("aria-disabled") !== "true" &&
                    !element.closest("[inert]") &&
                    element.getClientRects().length > 0 &&
                    getComputedStyle(element).visibility !== "hidden"
                );
            });
        }

        function focusFirstElement() {
            const elements = getFocusableElements();

            if (elements.length > 0) {
                elements[0].focus();
            } else {
                sidebar.focus();
            }
        }

        // --------------------------------------
        // 2.3 Open Drawer
        // --------------------------------------

        function openDrawer() {
            if (desktopMedia.matches || isOpen) {
                return;
            }

            previousFocus = document.activeElement;

            // ปิด Account Dropdown ก่อนเปิด Drawer
            document.querySelectorAll("details[data-account-dropdown]").forEach((dropdown) => {
                dropdown.open = false;
            });

            isOpen = true;

            sidebar.dataset.mobileOpen = "true";
            sidebar.dataset.collapsed = "false";

            sidebar.setAttribute("role", "dialog");
            sidebar.setAttribute("aria-modal", "true");

            sidebar.setAttribute("aria-labelledby", "mobile-sidebar-title");

            sidebar.setAttribute("tabindex", "-1");

            backdrop.hidden = false;
            heading.hidden = false;

            toggle.setAttribute("aria-expanded", "true");

            toggle.setAttribute("aria-label", `ปิด${drawerLabel}`);

            toggle.title = `ปิด${drawerLabel}`;

            // ย้าย Focus เข้าสู่ Drawer
            closeButton.focus();

            lockBackground();
        }

        // --------------------------------------
        // 2.4 Close Drawer
        // --------------------------------------

        function closeDrawer(restoreFocus = true) {
            const wasOpen = isOpen;

            isOpen = false;

            sidebar.dataset.mobileOpen = "false";

            sidebar.removeAttribute("role");
            sidebar.removeAttribute("aria-modal");
            sidebar.removeAttribute("aria-labelledby");
            sidebar.removeAttribute("tabindex");

            backdrop.hidden = true;
            heading.hidden = true;

            toggle.setAttribute("aria-expanded", "false");

            toggle.setAttribute("aria-label", `เปิด${drawerLabel}`);

            toggle.title = `เปิด${drawerLabel}`;

            if (wasOpen) {
                unlockBackground();

                if (restoreFocus) {
                    const focusTarget =
                        previousFocus instanceof HTMLElement &&
                        previousFocus.isConnected &&
                        previousFocus.getClientRects().length > 0
                            ? previousFocus
                            : toggle;

                    focusTarget.focus();
                }
            }

            previousFocus = null;
        }

        // --------------------------------------
        // 2.5 Drawer Events
        // --------------------------------------

        toggle.addEventListener("click", () => {
            if (isOpen) {
                closeDrawer();
            } else {
                openDrawer();
            }
        });

        closeButton.addEventListener("click", () => {
            closeDrawer();
        });

        backdrop.addEventListener("click", () => {
            closeDrawer();
        });

        // --------------------------------------
        // 2.6 Keyboard Accessibility
        // --------------------------------------

        document.addEventListener("keydown", (event) => {
            if (!isOpen) {
                return;
            }

            // Escape เพื่อปิด Drawer
            if (event.key === "Escape") {
                event.preventDefault();

                closeDrawer();

                return;
            }

            // Focus Trap
            if (event.key !== "Tab") {
                return;
            }

            const elements = getFocusableElements();

            if (elements.length === 0) {
                event.preventDefault();

                sidebar.focus();

                return;
            }

            const first = elements[0];

            const last = elements[elements.length - 1];

            const active = document.activeElement;

            // ป้องกัน Focus ออกนอก Drawer
            if (!elements.includes(active)) {
                event.preventDefault();

                (event.shiftKey ? last : first).focus();

                return;
            }

            // Shift + Tab จากรายการแรก
            if (event.shiftKey && active === first) {
                event.preventDefault();

                last.focus();

                // Tab จากรายการสุดท้าย
            } else if (!event.shiftKey && active === last) {
                event.preventDefault();

                first.focus();
            }
        });

        // ป้องกัน Focus หลุดจาก Drawer
        document.addEventListener("focusin", (event) => {
            if (isOpen && !sidebar.contains(event.target)) {
                focusFirstElement();
            }
        });

        // --------------------------------------
        // 2.7 Responsive State Reset
        // --------------------------------------

        desktopMedia.addEventListener("change", () => {
            const wasOpen = isOpen;

            const focusInSidebar = sidebar.contains(document.activeElement);

            const focusOnDesktopToggle = document.activeElement === desktopToggle;

            closeDrawer(false);

            if (desktopMedia.matches) {
                // คืน Focus เมื่อเปลี่ยนเป็น Desktop
                if (wasOpen && desktopToggle) {
                    desktopToggle.focus();
                }
            } else {
                // ป้องกัน Focus ค้างบน Sidebar
                // ที่กำลังจะถูกซ่อน
                if (focusInSidebar || focusOnDesktopToggle) {
                    toggle.focus();
                }
            }
        });

        // --------------------------------------
        // 2.8 Initial State
        // --------------------------------------

        closeDrawer(false);

        // แสดงปุ่มเมื่อ Drawer พร้อมใช้งาน
        toggle.hidden = false;
    }

    // ==========================================
    // 3. Account Dropdown
    // ==========================================

    function initAccountDropdown() {
        const dropdowns = Array.from(document.querySelectorAll("details[data-account-dropdown]"));

        if (dropdowns.length === 0) {
            return;
        }

        // คลิกพื้นที่ภายนอกเพื่อปิด
        document.addEventListener("click", (event) => {
            dropdowns.forEach((dropdown) => {
                if (dropdown.open && !dropdown.contains(event.target)) {
                    dropdown.open = false;
                }
            });
        });

        // Escape เพื่อปิดและคืน Focus
        document.addEventListener("keydown", (event) => {
            if (event.key !== "Escape") {
                return;
            }

            dropdowns.forEach((dropdown) => {
                if (!dropdown.open) {
                    return;
                }

                dropdown.open = false;

                dropdown.querySelector("summary")?.focus();

                event.preventDefault();
            });
        });
    }

    // ==========================================
    // 4. Initialize Dashboard
    // ==========================================

    function initDashboard() {
        initDesktopSidebar();

        initMobileDrawer();

        initAccountDropdown();
    }

    if (document.readyState === "loading") {
        document.addEventListener("DOMContentLoaded", initDashboard, { once: true });
    } else {
        initDashboard();
    }
})();
