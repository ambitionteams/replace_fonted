/**
 * The dotted horizon of the Super Intelligence page: the top of a slowly turning globe of dots. Dots near the pointer
 * wake up, and now and then a signal jumps from one dot to another. One still frame with prefers-reduced-motion.
 */
const DOTS = 6000;
const SIGNALS = 5;

export function initHorizon(canvas) {
    const ctx = canvas.getContext('2d');
    if (!ctx) return;
    const css = getComputedStyle(document.documentElement);
    const palette = ['cobalt', 'indigo', 'violet', 'rose'].map((name) => toRgb(css.getPropertyValue(`--color-${name}`).trim()));
    const still = matchMedia('(prefers-reduced-motion: reduce)');
    const pointer = { x: -999, y: -999 };
    const signals = [];
    let w = 0, h = 0, radius = 0, cx = 0, cy = 0, frame = 0, visible = true;

    // Even spread over the whole globe (Fibonacci sphere); only the front of the upper cap is ever painted.
    const points = Array.from({ length: DOTS }, (_, i) => {
        const y = 1 - (2 * (i + 0.5)) / DOTS;
        return { y, r: Math.sqrt(1 - y * y), a: i * 2.399963 };
    });

    const colour = (t) => {
        const at = Math.min(0.999, Math.max(0, t)) * (palette.length - 1);
        const i = Math.floor(at);
        return palette[i].map((c, k) => Math.round(c + (palette[i + 1][k] - c) * (at - i))).join(' ');
    };

    const resize = () => {
        const dpr = Math.min(devicePixelRatio || 1, 2);
        w = canvas.clientWidth;
        h = canvas.clientHeight;
        canvas.width = w * dpr;
        canvas.height = h * dpr;
        ctx.setTransform(dpr, 0, 0, dpr, 0, 0);
        radius = Math.max(w * 0.56, h * 1.3);
        cx = w / 2;
        cy = h * 0.14 + radius;
        draw(performance.now());
    };

    function draw(now) {
        if (!w) return; // not laid out yet
        ctx.clearRect(0, 0, w, h);
        const turn = now / 24000;
        const tilt = 0.42;
        const lit = [];
        for (const p of points) {
            const x = Math.cos(p.a + turn) * p.r;
            const z0 = Math.sin(p.a + turn) * p.r;
            const y = p.y * Math.cos(tilt) - z0 * Math.sin(tilt);
            const z = p.y * Math.sin(tilt) + z0 * Math.cos(tilt);
            if (z < 0) continue;
            const sx = cx + x * radius;
            const sy = cy - y * radius;
            if (sy > h + 4 || sx < -4 || sx > w + 4) continue;
            const near = Math.max(0, 1 - Math.hypot(sx - pointer.x, sy - pointer.y) / 130);
            const fade = 1 - Math.max(0, (sy - h * 0.55) / (h * 0.45)) * 0.75;
            ctx.fillStyle = `rgb(${colour(sx / w)} / ${Math.min(1, (0.3 + z * 0.55) * fade + near * 0.6)})`;
            ctx.beginPath();
            ctx.arc(sx, sy, 1 + z * 1.1 + near * 2.6, 0, 6.2832);
            ctx.fill();
            if (z > 0.12 && sy < h * 0.8) lit.push([sx, sy]);
        }
        if (!still.matches) drawSignals(now, lit);
    }

    function drawSignals(now, lit) {
        if (signals.length < SIGNALS && lit.length > 1 && Math.random() < 0.03) {
            const from = lit[Math.floor(Math.random() * lit.length)];
            const to = lit.filter(([x, y]) => { const d = Math.hypot(x - from[0], y - from[1]); return d > 90 && d < 320; });
            if (to.length) signals.push({ from, to: to[Math.floor(Math.random() * to.length)], start: now, life: 1500 });
        }
        for (let i = signals.length - 1; i >= 0; i--) {
            const s = signals[i];
            const t = (now - s.start) / s.life;
            if (t >= 1) { signals.splice(i, 1); continue; }
            const [x1, y1] = s.from, [x2, y2] = s.to;
            const mx = (x1 + x2) / 2, my = Math.min(y1, y2) - Math.hypot(x2 - x1, y2 - y1) * 0.35;
            const at = (u) => [(1 - u) ** 2 * x1 + 2 * (1 - u) * u * mx + u * u * x2, (1 - u) ** 2 * y1 + 2 * (1 - u) * u * my + u * u * y2];
            const head = Math.min(1, t * 1.4), tail = Math.max(0, t * 1.4 - 0.4);
            ctx.strokeStyle = `rgb(${colour(x1 / w)} / .85)`;
            ctx.lineWidth = 1.75;
            ctx.lineCap = 'round';
            ctx.beginPath();
            for (let k = 0; k <= 16; k++) ctx.lineTo(...at(tail + ((head - tail) * k) / 16));
            ctx.stroke();
        }
    }

    const loop = (now) => {
        draw(now);
        frame = visible && !still.matches ? requestAnimationFrame(loop) : 0;
    };
    const wake = () => { if (!frame && visible && !still.matches) frame = requestAnimationFrame(loop); };

    const area = canvas.closest('section');
    area.addEventListener('pointermove', (e) => {
        const box = canvas.getBoundingClientRect();
        pointer.x = e.clientX - box.left;
        pointer.y = e.clientY - box.top;
    });
    area.addEventListener('pointerleave', () => { pointer.x = pointer.y = -999; });
    new ResizeObserver(resize).observe(canvas);
    new IntersectionObserver(([entry]) => { visible = entry.isIntersecting; wake(); }).observe(canvas);
    still.addEventListener('change', wake);
    wake();
}

/** "#2563eb" or any CSS colour as [r, g, b]. */
function toRgb(value) {
    const probe = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
    probe.fillStyle = value;
    probe.fillRect(0, 0, 1, 1);
    return [...probe.getImageData(0, 0, 1, 1).data].slice(0, 3);
}
