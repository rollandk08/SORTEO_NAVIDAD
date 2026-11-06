import { gsap } from 'gsap';

export function mountTree(scene) {
    const skip = scene.querySelector('[data-skip-tree]');
    const replay = scene.querySelector('[data-replay-tree]');
    const status = scene.querySelector('[data-tree-status]');
    const notes = document.querySelectorAll('[data-tree-notes]');
    const motion = window.matchMedia('(prefers-reduced-motion: reduce)');
    const pick = selector => [...scene.querySelectorAll(selector)];
    const links = pick('[data-open-note]');
    const dialog = document.querySelector('[data-note-dialog]');
    const noteTitle = dialog.querySelector('[data-note-title]');
    const noteBody = dialog.querySelector('[data-note-body]');
    const moveForm = scene.querySelector('[data-move-on-tree]');
    const moveInstructions = scene.querySelector('[data-move-instructions]');
    const moveStatus = scene.querySelector('[data-move-status]');
    const moveButtons = [...moveForm.querySelectorAll('button[name="hook"]')];
    const startMove = document.querySelector('[data-start-move]');
    let moving = false;
    let savingMove = false;
    const selectedId = Number(dialog.dataset.selectedCard);
    const selectedCard = document.getElementById(selectedId ? `card-${selectedId}` : window.location.hash.slice(1));
    let activeNote;

    function openCard(card, trigger = null) {
        if (!card?.matches('[data-card-name]') || typeof dialog.showModal !== 'function') return;
        if (activeNote || moving) return;

        const source = trigger ?? links.find(link => link.dataset.openNote === card.id);
        const origin = source?.getBoundingClientRect();
        const content = card.querySelector('.paper-content');
        activeNote = { card, content, source };
        noteTitle.textContent = card.dataset.cardName;
        noteBody.append(content);
        dialog.showModal();
        if (motion.matches || !dialog.animate) return;

        const box = dialog.getBoundingClientRect();
        const onScreen = origin && origin.bottom > 0 && origin.top < window.innerHeight;
        const start = onScreen
            ? `translate(${origin.x + (origin.width - box.width) / 2 - box.x}px, ${origin.y + (origin.height - box.height) / 2 - box.y}px) scale(${origin.width / box.width}, ${origin.height / box.height})`
            : 'scale(.94)';

        dialog.animate([{ transform: start, opacity: .7 }, { transform: 'none', opacity: 1 }], {
            duration: 390,
            easing: 'cubic-bezier(.2,.8,.24,1)',
        });
    }

    dialog.addEventListener('close', () => {
        if (!activeNote) return;
        const { card, content, source } = activeNote;
        card.append(content);
        activeNote = null;
        if (moving) {
            moveButtons[0]?.focus({ preventScroll: true });
        } else {
            source?.focus({ preventScroll: true });
        }
    });

    dialog.addEventListener('click', event => {
        if (event.target !== dialog) return;
        const { left, right, top, bottom } = dialog.getBoundingClientRect();
        if (event.clientX < left || event.clientX > right || event.clientY < top || event.clientY > bottom) {
            dialog.close();
        }
    });

    for (const link of links) {
        link.addEventListener('click', () => openCard(document.getElementById(link.dataset.openNote), link));
    }

    function setMoving(enabled) {
        moving = enabled;
        moveForm.hidden = !enabled;
        moveInstructions.hidden = !enabled;
        replay.disabled = enabled;
        for (const link of links) link.disabled = enabled;
    }

    if (startMove && moveButtons.length) {
        startMove.hidden = false;
        startMove.addEventListener('click', () => {
            setMoving(true);
            dialog.close();
        });
    }

    scene.querySelector('[data-cancel-move]').addEventListener('click', () => {
        if (savingMove) return;
        setMoving(false);
        const ownerNote = startMove?.closest('[data-card-name]');
        openCard(ownerNote);
    });

    moveForm.addEventListener('submit', event => {
        if (savingMove) {
            event.preventDefault();
            return;
        }
        savingMove = true;
        moveStatus.textContent = 'Saving your new hook…';
    });

    if (scene.dataset.playIntro !== 'yes') {
        replay.hidden = false;
        replay.addEventListener('click', play);
        openCard(selectedCard);
        return;
    }

    function rememberIntro() {
        const token = document.querySelector('meta[name="csrf-token"]').content;
        fetch(scene.dataset.seenUrl, {
            method: 'POST',
            credentials: 'same-origin',
            keepalive: true,
            headers: { 'X-CSRF-TOKEN': token, Accept: 'application/json' },
        }).catch(() => {});
    }

    if (motion.matches) {
        rememberIntro();
        openCard(selectedCard);
        return;
    }

    replay.addEventListener('click', play);
    play();

    function play() {
        if (motion.matches) return;
        const replayFocused = document.activeElement === replay;
        notes.forEach(note => { note.hidden = true; });
        replay.hidden = true;
        skip.hidden = false;
        if (replayFocused) skip.focus({ preventScroll: true });
        status.textContent = 'The Christmas tree is growing.';

        const context = gsap.context(() => {
            gsap.timeline({ defaults: { ease: 'power2.out' }, onComplete: finish })
                .from('[data-roots] path', { strokeDasharray: 1, strokeDashoffset: 1, duration: .32 }, 0)
                .from('[data-trunk]', { scaleY: 0, opacity: 0, transformOrigin: '50% 100%', duration: .55 }, .22)
                .from('[data-branches] path', { scaleX: .05, opacity: 0, transformOrigin: '50% 80%', stagger: .08, duration: .43 }, .56)
                .from('[data-foliage]', { scale: .66, opacity: 0, transformOrigin: '50% 20%', stagger: .095, duration: .53 }, .88)
                .from('[data-bauble]', { opacity: 0, scale: .16, transformOrigin: '50% 30%', ease: 'back.out(1.7)', stagger: .03, duration: .36 }, 1.58)
                .from('[data-garland]', { opacity: 0, duration: .35 }, 2.04)
                .from('[data-light]', { scale: 0, transformOrigin: '50% 50%', stagger: .015, duration: .26 }, 2.13)
                .from('[data-star]', { opacity: 0, scale: .18, rotation: -20, transformOrigin: '50% 50%', ease: 'back.out(1.5)', duration: .59 }, 2.55);
        }, scene);

        function finish() {
            const hadFocus = document.activeElement === skip;
            context.revert();
            skip.removeEventListener('click', finish);
            motion.removeEventListener('change', finish);
            notes.forEach(note => { note.hidden = false; });
            skip.hidden = true;
            replay.hidden = false;
            status.textContent = 'The Christmas tree and wishlists are ready.';
            if (hadFocus) (links[0] ?? replay).focus({ preventScroll: true });
            if (scene.dataset.playIntro === 'yes') {
                scene.dataset.playIntro = 'no';
                rememberIntro();
                openCard(selectedCard);
            }
        }

        skip.addEventListener('click', finish, { once: true });
        motion.addEventListener('change', finish, { once: true });
    }
}
