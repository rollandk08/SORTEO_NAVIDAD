import Alpine from '@alpinejs/csp';
import christmasDice from './christmas-dice';
import { mountWeather } from './holiday-weather';

Alpine.data('invitationClipboard', () => ({
    feedback: '',
    async copyCode() {
        const field = this.$refs.code;
        try {
            await navigator.clipboard.writeText(field.value);
            this.feedback = 'Código copiado.';
        } catch {
            field.focus();
            field.select();
            this.feedback = 'Copia el código seleccionado con tu teclado o menú de selección.';
        }
    },
}));

Alpine.data('christmasDice', christmasDice);
window.Alpine = Alpine;
Alpine.start();

document.querySelectorAll('[data-holiday-weather]').forEach(mountWeather);

const tree = document.querySelector('[data-tree]');
if (tree) {
    import('./christmas-tree').then(({ mountTree }) => mountTree(tree)).catch(() => {
        document.querySelectorAll('[data-tree-notes]').forEach(note => { note.hidden = false; });
        tree.querySelector('[data-skip-tree]').hidden = true;
    });
}

for (const form of document.querySelectorAll('[data-wishlist-save]')) {
    const button = form.querySelector('button[type="submit"]');
    form.addEventListener('submit', () => {
        button.disabled = true;
        button.textContent = 'Saving…';
        form.querySelector('[data-save-status]').textContent = 'Saving your wishlist.';
    });
}

window.addEventListener('pageshow', event => {
    if (event.persisted && (tree || document.querySelector('.dice-scene'))) window.location.reload();
});
