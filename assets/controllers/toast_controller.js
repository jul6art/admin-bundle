import { Controller } from '@hotwired/stimulus';

const COLOR_CLASSES = {
    success: 'bg-emerald-50 border-emerald-200 text-emerald-700',
    error:   'bg-red-50 border-red-200 text-red-700',
    warning: 'bg-amber-50 border-amber-200 text-amber-700',
    info:    'bg-accent-50 border-accent-200 text-accent-700',
};

const AUTO_DISMISS_DELAY = 3500;

// Long enough for a screen reader to have registered the empty live region before its text arrives.
const ANNOUNCE_DELAY = 150;

export default class extends Controller {
    static targets = ['item', 'polite', 'assertive'];

    connect() {
        this._onToastEvent = (event) => this._addToast(event.detail.message, event.detail.type ?? 'info');
        document.addEventListener('ui:toast', this._onToastEvent);
        // The toasts rendered by the server: announced now that the controller is here.
        this.itemTargets.forEach((item) => {
            this._announce(item.querySelector('span')?.textContent ?? '', item.dataset.type ?? 'info');
            this._scheduleAutoDismiss(item);
        });
    }

    disconnect() {
        document.removeEventListener('ui:toast', this._onToastEvent);
    }

    close(event) {
        const item = event.currentTarget.closest('[data-ui--toast-target="item"]');
        this._dismiss(item);
    }

    // --- private ---

    _addToast(message, type) {
        const colors = COLOR_CLASSES[type] ?? COLOR_CLASSES.info;
        const closeLabel = this.element.dataset.uiToastCloseLabel ?? 'Close';

        const item = document.createElement('div');
        item.setAttribute('data-ui--toast-target', 'item');
        item.dataset.type = type;
        if (type === 'success') {
            item.dataset.autodismiss = '1';
        }
        item.className = `pointer-events-auto flex items-center justify-between gap-3 px-4 py-3 rounded-xl border shadow-lg text-sm transition-all duration-200 ${colors}`;

        // ⚠️ Built node by node, never with `innerHTML`: a message can carry a value someone typed
        // (a name in « « %subject% » supprimé »), and it would run as HTML.
        const text = document.createElement('span');
        text.textContent = String(message ?? '');

        const close = document.createElement('button');
        close.type = 'button';
        close.dataset.action = 'ui--toast#close';
        close.className = 'ml-2 flex-shrink-0 text-current opacity-60 hover:opacity-100 transition-opacity';
        close.setAttribute('aria-label', closeLabel);
        close.textContent = '✕';

        item.append(text, close);

        this.element.appendChild(item);
        this._announce(text.textContent, type);
        this._scheduleAutoDismiss(item);
    }

    /**
     * Writes a toast's text into its live region — the alert one for an error, the polite one otherwise. Messages
     * that arrive together are read one after the other; the region is emptied first, so the same text twice is
     * announced twice.
     */
    _announce(message, type) {
        const text = String(message ?? '').trim();
        const hasRegion = 'error' === type ? this.hasAssertiveTarget : this.hasPoliteTarget;
        if ('' === text || !hasRegion) {
            return;
        }
        const region = 'error' === type ? this.assertiveTarget : this.politeTarget;
        this._pending ??= new Map();
        const queued = [...(this._pending.get(region) ?? []), text];
        this._pending.set(region, queued);
        window.clearTimeout(region._announceTimer);
        region.textContent = '';
        region._announceTimer = window.setTimeout(() => {
            region.textContent = queued.join(' ');
            this._pending.delete(region);
        }, ANNOUNCE_DELAY);
    }

    _scheduleAutoDismiss(item) {
        if (!item.dataset.autodismiss) {
            return;
        }
        window.setTimeout(() => this._dismiss(item), AUTO_DISMISS_DELAY);
    }

    _dismiss(item) {
        if (!item) {
            return;
        }
        item.classList.add('opacity-0', 'translate-y-1');
        window.setTimeout(() => item.remove(), 220);
    }
}

