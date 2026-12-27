/*
 * Tooltips for icon-only buttons (.og-icon-btn): the button's data-tooltip, or else its aria-label,
 * shown on mouse hover and keyboard focus, never on touch. WCAG 1.4.13: the tooltip stays while the
 * pointer is on it, and Esc hides it before anything else sees the key, so the lightbox only closes
 * on the second Esc. It is aria-hidden, because the button already has the name. Inside the photo view it is
 * appended there, so it takes the viewer colours (.og-viewer).
 */
const BUTTON = '.og-icon-btn[aria-label], .og-icon-btn[data-tooltip]';
const GAP = 6;
const EDGE = 8;

let tip = null;
let owner = null;
let dismissed = null;

function show(button) {
    const text = button.dataset.tooltip || button.getAttribute('aria-label');
    if (!text) return;

    if (!tip) {
        tip = document.createElement('div');
        tip.className = 'og-tooltip';
        tip.setAttribute('aria-hidden', 'true');
        tip.addEventListener('pointerleave', (event) => {
            if (!owner?.contains(event.relatedTarget)) hide();
        });
    }

    tip.textContent = text;
    (button.closest('.og-viewer') ?? document.body).append(tip);
    owner = button;

    // Below the button, or above it when there is no room (a toolbar at the bottom), and inside the window.
    const box = button.getBoundingClientRect();
    const { width, height } = tip.getBoundingClientRect();
    const below = box.bottom + GAP;
    tip.style.top = `${below + height > innerHeight - EDGE ? box.top - GAP - height : below}px`;
    tip.style.left = `${Math.min(Math.max(box.left + box.width / 2 - width / 2, EDGE), innerWidth - width - EDGE)}px`;
}

function hide() {
    tip?.remove();
    owner = null;
}

document.addEventListener('pointerover', (event) => {
    const button = event.target.closest?.(BUTTON);
    if (event.pointerType !== 'touch' && button && button !== owner && button !== dismissed) show(button);
});

document.addEventListener('pointerout', (event) => {
    const button = event.target.closest?.(BUTTON);
    const to = event.relatedTarget;
    if (!button || button.contains(to) || tip?.contains(to)) return;
    if (button === dismissed) dismissed = null;
    if (button === owner) hide();
});

document.addEventListener('focusin', (event) => {
    const button = event.target.closest?.(BUTTON);
    dismissed = null;
    if (button?.matches(':focus-visible')) show(button);
});

document.addEventListener('focusout', (event) => {
    if (event.target === owner) hide();
});

// A press changes what some buttons do (play and pause), so the old name goes.
document.addEventListener('click', hide, true);
window.addEventListener('scroll', hide, { capture: true, passive: true });

window.addEventListener('keydown', (event) => {
    if (event.key !== 'Escape' || !owner) return;
    dismissed = owner;
    hide();
    event.preventDefault();
    event.stopPropagation();
}, true);
