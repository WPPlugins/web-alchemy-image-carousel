(() => {
    'use strict';
    const instances = new Map();
    function initialize(root) {
        if (instances.has(root)) return;
        const viewport = root.querySelector('.waic-viewport');
        const slides = [...root.querySelectorAll('.waic-slide')];
        if (!viewport || !slides.length) return;
        const previous = root.querySelector('[data-waic-action="prev"]');
        const next = root.querySelector('[data-waic-action="next"]');
        const position = root.querySelector('.waic-position');
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        const listeners = [];
        let frame = 0;
        const listen = (target, name, callback, options) => {
            target.addEventListener(name, callback, options);
            listeners.push(() => target.removeEventListener(name, callback, options));
        };
        const rtl = () => getComputedStyle(viewport).direction === 'rtl';
        const offset = () => Math.max(0, rtl() ? -viewport.scrollLeft : viewport.scrollLeft);
        const maximum = () => Math.max(0, viewport.scrollWidth - viewport.clientWidth);
        const step = () => slides.length > 1 ? Math.abs(slides[1].offsetLeft - slides[0].offsetLeft) : slides[0].clientWidth;
        function update() {
            const x = offset(), max = maximum();
            previous.disabled = x <= 1;
            next.disabled = max <= 1 || x >= max - 1;
            const index = max > 1 && x >= max - 1 ? slides.length - 1 : Math.min(slides.length - 1, Math.round(x / (step() || 1)));
            position.textContent = `${index + 1} / ${slides.length}`;
            root.dataset.waicIndex = String(index);
            root.dataset.waicReduced = String(reduced.matches);
            root.dataset.waicRtl = String(rtl());
        }
        function go(value) {
            const x = Math.max(0, Math.min(maximum(), value));
            viewport.scrollTo({left: rtl() ? -x : x, behavior: reduced.matches ? 'instant' : 'smooth'});
        }
        listen(previous, 'click', () => go(offset() - step()));
        listen(next, 'click', () => go(offset() + step()));
        listen(viewport, 'keydown', event => {
            if (event.target !== viewport || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey) return;
            const forwards = rtl() ? 'ArrowLeft' : 'ArrowRight';
            const backwards = rtl() ? 'ArrowRight' : 'ArrowLeft';
            if (![forwards, backwards, 'Home', 'End'].includes(event.key)) return;
            event.preventDefault();
            if (event.key === 'Home') go(0);
            else if (event.key === 'End') go(maximum());
            else go(offset() + (event.key === forwards ? step() : -step()));
        });
        listen(viewport, 'scroll', () => {
            cancelAnimationFrame(frame);
            frame = requestAnimationFrame(update);
        }, {passive: true});
        listen(reduced, 'change', update);
        let resize;
        if ('ResizeObserver' in window) {
            resize = new ResizeObserver(update);
            resize.observe(viewport);
        } else listen(window, 'resize', update);
        root.classList.add('waic-enhanced');
        update();
        instances.set(root, () => {
            cancelAnimationFrame(frame);
            if (resize) resize.disconnect();
            listeners.forEach(remove => remove());
            instances.delete(root);
        });
    }
    function scan() {
        document.querySelectorAll('.waic-carousel').forEach(initialize);
        for (const [root, destroy] of instances) if (!root.isConnected) destroy();
    }
    function start() {
        scan();
        new MutationObserver(records => {
            if (records.some(record => [...record.addedNodes, ...record.removedNodes].some(node => node.nodeType === 1 && (node.matches('.waic-carousel') || node.querySelector('.waic-carousel'))))) scan();
        }).observe(document.body, {childList: true, subtree: true});
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, {once: true});
    else start();
})();
