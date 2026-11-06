const reducedMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;

export default () => ({
    busy: false,
    async roll(event) {
        event.preventDefault();
        const { form, rollButton, cube, carrier, shadow, confetti, rollStatus, rollError, retry, result, resultHeading, recipient } = this.$refs;
        if (this.busy || rollButton.disabled) return;

        this.busy = true;
        rollButton.disabled = true;
        rollButton.textContent = 'Rolling…';
        rollStatus.textContent = 'Saving your one-time roll…';
        form.setAttribute('aria-busy', 'true');

        const animate = !reducedMotion();
        if (animate) {
            for (const element of [cube, carrier, shadow]) element.classList.add('is-rolling');
        }
        const landing = animate
            ? Promise.race([
                new Promise(resolve => cube.addEventListener('animationend', resolve, { once: true })),
                new Promise(resolve => window.setTimeout(resolve, 1350)),
            ])
            : Promise.resolve();

        const controller = new AbortController();
        const timeout = window.setTimeout(() => controller.abort(), 12000);
        try {
            const response = await fetch(form.action, {
                method: 'POST',
                body: new FormData(form),
                credentials: 'same-origin',
                redirect: 'error',
                headers: { Accept: 'application/json' },
                signal: controller.signal,
            });
            if (response.status === 422) {
                window.location.replace(retry.href);
                return;
            }
            if (!response.ok) throw new Error('Roll unavailable');
            const data = await response.json();
            if (typeof data.name !== 'string') throw new Error('Invalid response');

            window.clearTimeout(timeout);
            rollStatus.textContent = animate ? 'Your result is saved. The dice is landing…' : '';
            await landing;

            recipient.textContent = data.name;
            result.hidden = false;
            this.$refs.lockedTree.hidden = true;
            this.$refs.treeHint.hidden = true;
            this.$refs.treeLink.hidden = false;
            result.classList.add('just-revealed');
            if (animate) confetti.classList.add('is-celebrating');
            rollButton.textContent = 'Roll recorded';
            rollStatus.textContent = '';
            resultHeading.focus({ preventScroll: true });
            result.scrollIntoView({ block: 'nearest', behavior: animate ? 'smooth' : 'auto' });
        } catch {
            rollButton.textContent = 'Roll the Christmas Dice';
            rollStatus.textContent = '';
            rollError.textContent = 'We could not confirm your roll. Check your saved result before trying again.';
            retry.hidden = false;
        } finally {
            window.clearTimeout(timeout);
            form.removeAttribute('aria-busy');
            this.busy = false;
        }
    },
});
