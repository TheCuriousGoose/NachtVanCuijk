/*
 * Dragging in a vertical list with mouse, pen and finger (pointer events, so no library needed).
 * The handle keeps the pointer; a line shows where the dragged thing will land.
 */
export function draggable(handle, { document, items, from, line, scroller = null, onDrop }) {
    handle.addEventListener('pointerdown', (down) => {
        if (down.button !== 0) {
            return;
        }

        down.preventDefault();
        const window = document.defaultView;
        const source = from();
        let moved = false;
        let target = null;
        let pointer = down.clientY;
        let frame = 0;

        try {
            handle.setPointerCapture(down.pointerId);
        } catch {
            // A pointer that is already gone.
        }

        const place = () => {
            const list = items();
            // The gap the pointer is in: 0 is above the first one.
            let gap = list.findIndex((element) => {
                const box = element.getBoundingClientRect();

                return pointer < box.top + box.height / 2;
            });
            gap = gap === -1 ? list.length : gap;
            target = gap > source ? gap - 1 : gap;
            const box = gap < list.length ? list[gap].getBoundingClientRect() : list.at(-1).getBoundingClientRect();
            line(gap < list.length ? box.top : box.bottom, box, target !== source);
        };

        // Near the top or bottom the page scrolls along.
        const scroll = () => {
            const box = scroller ? scroller.getBoundingClientRect() : { top: 0, bottom: window.innerHeight };
            const edge = 64;
            const speed = pointer < box.top + edge ? -12 : pointer > box.bottom - edge ? 12 : 0;

            if (speed && moved) {
                if (scroller) {
                    scroller.scrollTop += speed;
                } else {
                    window.scrollBy(0, speed);
                }

                place();
            }

            frame = window.requestAnimationFrame(scroll);
        };

        const move = (event) => {
            pointer = event.clientY;

            if (!moved && Math.abs(event.clientY - down.clientY) < 4) {
                return;
            }

            if (!moved) {
                moved = true;
                document.documentElement.setAttribute('data-editor-dragging', '');
            }

            place();
        };

        const stop = (commit) => {
            window.cancelAnimationFrame(frame);
            handle.removeEventListener('pointermove', move);
            handle.removeEventListener('pointerup', up);
            handle.removeEventListener('pointercancel', cancel);
            document.removeEventListener('keydown', key, true);
            document.documentElement.removeAttribute('data-editor-dragging');
            line(null);

            if (commit && moved && target !== null && target !== source) {
                onDrop(source, target);
            }
        };
        const up = () => stop(true);
        const cancel = () => stop(false);
        const key = (event) => {
            if (event.key === 'Escape') {
                event.preventDefault();
                event.stopPropagation();
                stop(false);
            }
        };

        handle.addEventListener('pointermove', move);
        handle.addEventListener('pointerup', up);
        handle.addEventListener('pointercancel', cancel);
        document.addEventListener('keydown', key, true);
        frame = window.requestAnimationFrame(scroll);
    });
}
