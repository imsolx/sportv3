(() => {
    "use strict";

    if (!CSS.supports("scrollbar-width", "none")) {
        return;
    }

    const root = document.documentElement;
    const reducedMotion = window.matchMedia("(prefers-reduced-motion: reduce)");
    const forcedColors = window.matchMedia("(forced-colors: active)");
    const previousPositions = new WeakMap();
    const animations = new WeakMap();

    const vertical = createIndicator("vertical");
    const horizontal = createIndicator("horizontal");
    let pendingSource;
    let activeSource;
    let frame;
    let restTimer;
    let hideTimer;

    function createIndicator(axis) {
        const indicator = document.createElement("span");
        indicator.className = "scroll-indicator scroll-indicator--" + axis;
        indicator.setAttribute("aria-hidden", "true");
        return indicator;
    }

    function stopAnimation(indicator) {
        const state = animations.get(indicator);
        if (state?.frame != null) {
            window.cancelAnimationFrame(state.frame);
        }
        return state;
    }

    function hideIndicator(indicator) {
        stopAnimation(indicator);
        animations.delete(indicator);
        indicator.classList.remove("is-visible");
    }

    function hide() {
        hideIndicator(vertical);
        hideIndicator(horizontal);
    }

    function draw(indicator, position, scrollRange, start, trackLength, edge, sideways, movement) {
        const padding = 5;
        const thickness = 4;
        const available = trackLength - padding * 2;
        if (available <= 0 || scrollRange <= 0) {
            hideIndicator(indicator);
            return;
        }

        const restLength = Math.min(available, 18);
        const stretch = reducedMotion.matches ? 0 : Math.min(16, movement * 0.24);
        const targetLength = Math.min(available, restLength + stretch);
        const previous = stopAnimation(indicator);
        const initialLength = Math.min(available, previous?.length ?? restLength);
        const progress = Math.min(1, Math.max(0, position / scrollRange));
        const across = edge - thickness - padding;
        const state = { length: initialLength, frame: null };
        animations.set(indicator, state);

        function paint(length) {
            state.length = length;
            const offset = start + padding + (available - length) * progress;
            const x = sideways ? offset : across;
            const y = sideways ? across : offset;
            indicator.style.setProperty("--scroll-indicator-length", length + "px");
            indicator.style.transform = "translate(" + x + "px," + y + "px)";
        }

        indicator.classList.add("is-visible");

        if (reducedMotion.matches || initialLength === targetLength) {
            paint(targetLength);
            return;
        }

        paint(initialLength);
        const duration = movement ? 120 : 180;
        let startedAt;

        function slide(time) {
            startedAt ??= time;
            const elapsed = Math.min(1, (time - startedAt) / duration);
            const eased = 1 - (1 - elapsed) ** 3;
            paint(initialLength + (targetLength - initialLength) * eased);
            state.frame = elapsed < 1 ? window.requestAnimationFrame(slide) : null;
        }

        state.frame = window.requestAnimationFrame(slide);
    }

    function update() {
        frame = null;
        const source = pendingSource;
        if (!source.isConnected || forcedColors.matches) {
            hide();
            return;
        }

        if (activeSource !== source) {
            hide();
            activeSource = source;
        }

        const viewport = source === document.scrollingElement;
        const rect = source.getBoundingClientRect();
        const left = viewport ? 0 : Math.max(0, rect.left + source.clientLeft);
        const top = viewport ? 0 : Math.max(0, rect.top + source.clientTop);
        const right = viewport ? root.clientWidth : Math.min(root.clientWidth, rect.left + source.clientLeft + source.clientWidth);
        const bottom = viewport ? root.clientHeight : Math.min(root.clientHeight, rect.top + source.clientTop + source.clientHeight);
        const previous = previousPositions.get(source) || { top: 0, left: 0 };
        const position = { top: source.scrollTop, left: Math.abs(source.scrollLeft) };
        previousPositions.set(source, position);

        if (left >= right || top >= bottom) {
            hide();
            return;
        }

        // A native dialog paints above the page. Keep its indicator in that layer.
        const host = source.closest("dialog[open]") || document.body;
        if (vertical.parentElement !== host) {
            host.append(vertical, horizontal);
        }

        const movedY = Math.abs(position.top - previous.top);
        const movedX = Math.abs(position.left - previous.left);
        const drawVertical = (movement) => draw(
            vertical, position.top, source.scrollHeight - source.clientHeight, top, bottom - top, right, false, movement
        );
        const drawHorizontal = (movement) => draw(
            horizontal, position.left, source.scrollWidth - source.clientWidth, left, right - left, bottom, true, movement
        );

        if (movedY) drawVertical(movedY);
        if (movedX) drawHorizontal(movedX);
        if (!movedY && !movedX) return;

        clearTimeout(restTimer);
        clearTimeout(hideTimer);
        restTimer = setTimeout(() => {
            if (vertical.classList.contains("is-visible")) drawVertical(0);
            if (horizontal.classList.contains("is-visible")) drawHorizontal(0);
        }, 140);
        hideTimer = setTimeout(hide, 430);
    }

    document.addEventListener("scroll", (event) => {
        const source = event.target === document ? document.scrollingElement : event.target;
        if (!(source instanceof HTMLElement)) return;

        pendingSource = source;
        if (frame == null) {
            frame = window.requestAnimationFrame(update);
        }
    }, { capture: true, passive: true });

    window.addEventListener("resize", hide);
    forcedColors.addEventListener("change", hide);
    root.classList.add("has-scroll-indicators");
})();
