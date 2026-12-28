import Alpine from 'alpinejs';
import appearance from './appearance';
import lightbox from './lightbox';
import loadMore from './load-more';
import './image-dialogs';
import './tooltip';

window.Alpine = Alpine;

Alpine.data('ogLightbox', lightbox);
Alpine.data('ogLoadMore', loadMore);
Alpine.store('appearance', appearance);

Alpine.start();

/** Buttons marked busy by the submit guard; cleared when the page is shown again (Back from the bfcache). */
const busy = new Set();

// Bubble phase on purpose: Alpine and Livewire handlers have run (and may have cancelled the submit) by now.
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented || form.method !== 'post' || form.target || form.hasAttribute('data-no-busy')) return;

    const button = event.submitter ?? form.querySelector('[type=submit]');
    if (!button) return;

    if (busy.has(button)) {
        event.preventDefault();
        return;
    }

    busy.add(button);
    button.setAttribute('aria-busy', 'true');
});

window.addEventListener('pageshow', () => {
    busy.forEach((button) => button.removeAttribute('aria-busy'));
    busy.clear();
});

// Put the cursor on the first field the server rejected, unless something (autofocus) already has it.
document.addEventListener('DOMContentLoaded', () => {
    if (document.activeElement?.matches('input, textarea, select')) return;
    document.querySelector('[aria-invalid=true]')?.focus();
});
