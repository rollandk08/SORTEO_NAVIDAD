export function mountWeather(canvas) {
    const context = canvas.getContext('2d');
    if (!context) return;

    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const atmosphere = canvas.parentElement;
    let width = 0;
    let height = 0;
    let frame = 0;
    let previousTime = null;
    let visible = true;
    const flakes = Array.from({ length: 100 }, (_, index) => ({
        x: Math.random(),
        y: Math.random(),
        phase: Math.random() * Math.PI * 2,
        depth: Math.random(),
        warm: index % 7 === 0,
    }));

    function resize() {
        ({ width, height } = canvas.getBoundingClientRect());
        const ratio = window.devicePixelRatio || 1;
        canvas.width = Math.round(width * ratio);
        canvas.height = Math.round(height * ratio);
        context.setTransform(ratio, 0, 0, ratio, 0, 0);
    }

    function paint(time) {
        const delta = previousTime === null ? 0 : Math.min((time - previousTime) / 1000, .05);
        previousTime = time;
        context.clearRect(0, 0, width, height);

        for (const flake of flakes) {
            flake.y += delta * (42 + flake.depth * 115) / Math.max(height, 1);
            if (flake.y > 1.04) {
                flake.y = -.04;
                flake.x = Math.random();
            }
            flake.phase += delta * (.6 + flake.depth * .8);
            const x = flake.x * width + Math.sin(flake.phase) * (10 + flake.depth * 28);
            const y = flake.y * height;
            const radius = .7 + flake.depth * 2.1;
            context.fillStyle = flake.warm ? '#ffda96' : '#fff5e5';
            context.globalAlpha = .32 + flake.depth * .46;
            context.beginPath();
            context.ellipse(x, y, radius, radius * (1 + flake.depth * .45), -.24, 0, Math.PI * 2);
            context.fill();
        }
        frame = requestAnimationFrame(paint);
    }

    function update() {
        cancelAnimationFrame(frame);
        previousTime = null;
        atmosphere.classList.toggle('has-weather', !motion.matches);
        if (visible && !document.hidden && !motion.matches) {
            resize();
            frame = requestAnimationFrame(paint);
        }
    }

    new ResizeObserver(resize).observe(canvas);
    new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        update();
    }).observe(canvas);
    document.addEventListener('visibilitychange', update);
    motion.addEventListener('change', update);
    update();
}
