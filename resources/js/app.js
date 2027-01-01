// Registers the <trix-editor>/<trix-toolbar> custom elements globally as an
// import — used by resources/views/components/rich-text-editor.blade.php
// (admin Article body field). The
// component wires to it via native `trix-*` DOM events.
import Trix from 'trix';

// Trix only knows h1 and would turn the h2 headings in our articles into plain
// text on the first edit. The page title is the h1, so the editor makes h2.
Trix.config.blockAttributes.heading1.tagName = 'h2';

// Storefront catalog mega menu (spec 19 section 3.4). Alpine ships with Livewire,
// so we only register a component on its init event (no second Alpine).
document.addEventListener('alpine:init', () => {
    // Our own colour picker (the browser's one can't be closed from the page).
    // A click picks, a double click picks and closes. The value is #RRGGBB.
    window.Alpine.data('colourPicker', (read, write) => ({
        open: false,
        h: 0,
        s: 0,
        v: 1,
        dragging: false,
        get hex() {
            const f = (n) => {
                const k = (n + this.h / 60) % 6;
                const c = this.v - this.v * this.s * Math.max(0, Math.min(k, 4 - k, 1));
                return Math.round(c * 255).toString(16).padStart(2, '0');
            };
            return ('#' + f(5) + f(3) + f(1)).toUpperCase();
        },
        get hueColour() {
            return `hsl(${this.h} 100% 50%)`;
        },
        load(value) {
            const m = /^#([0-9a-f]{6})$/i.exec(value || '');
            if (!m) return false;
            const [r, g, b] = [0, 2, 4].map((i) => parseInt(m[1].slice(i, i + 2), 16) / 255);
            const max = Math.max(r, g, b);
            const d = max - Math.min(r, g, b);
            let h = 0;
            if (d) {
                if (max === r) h = ((g - b) / d) % 6;
                else if (max === g) h = (b - r) / d + 2;
                else h = (r - g) / d + 4;
            }
            // A grey keeps the hue the slider is on.
            if (d) this.h = Math.round((h * 60 + 360) % 360);
            this.s = max ? d / max : 0;
            this.v = max;
            return true;
        },
        toggle() {
            this.open = !this.open;
            if (this.open) this.load(read() || '#FFFFFF');
        },
        close() {
            this.open = false;
            this.dragging = false;
        },
        commit() {
            write(this.hex);
        },
        // The form redraws the product picture on "change": once per pick, not on every drag step.
        done() {
            this.$dispatch('change');
        },
        pick(event) {
            const box = this.$refs.area.getBoundingClientRect();
            this.s = Math.max(0, Math.min(1, (event.clientX - box.left) / box.width));
            this.v = 1 - Math.max(0, Math.min(1, (event.clientY - box.top) / box.height));
            this.commit();
        },
        nudge(ds, dv) {
            this.s = Math.max(0, Math.min(1, this.s + ds));
            this.v = Math.max(0, Math.min(1, this.v + dv));
            this.commit();
        },
        typed(value) {
            const code = value.trim().startsWith('#') ? value.trim() : '#' + value.trim();
            if (this.load(code)) this.commit();
        },
    }));

    window.Alpine.data('megaMenu', (startId = null) => ({
        open: false,
        pinned: false,
        timer: null,
        // Two-pane state (spec 22): the category whose pane is shown.
        active: startId,
        catTimer: null,
        last: null,
        prev: null,
        // "Menu aim": remember the last two pointer positions over the list
        // so a diagonal move toward the pane doesn't switch categories.
        track(e) {
            this.prev = this.last;
            this.last = { x: e.clientX, y: e.clientY };
        },
        aimingAtPane() {
            if (!this.prev || !this.last) return false;
            const dx = this.last.x - this.prev.x;
            const dy = Math.abs(this.last.y - this.prev.y);
            return dx > 0 && dx >= dy * 0.6;
        },
        hoverCat(id, e) {
            if (e.pointerType !== 'mouse') return;
            clearTimeout(this.catTimer);
            if (this.active === id) return;
            const delay = this.aimingAtPane() ? 300 : 120;
            this.catTimer = setTimeout(() => {
                // Still over that row? (left it during an aim → keep current pane)
                const row = this.$refs.list.querySelector(`[data-cat="${id}"]`);
                if (row && row.matches(':hover')) this.active = id;
            }, delay);
        },
        rows() {
            return [...this.$refs.list.querySelectorAll('a[data-cat]')];
        },
        moveFocus(step) {
            const rows = this.rows();
            if (!rows.length) return;
            let i = rows.indexOf(document.activeElement);
            if (step === 'first') i = 0;
            else if (step === 'last') i = rows.length - 1;
            else i = i < 0 ? 0 : (i + step + rows.length) % rows.length;
            rows[i].focus();
        },
        enterPane() {
            const pane = document.getElementById(`mega-pane-${this.active}`);
            pane?.querySelector('a')?.focus();
        },
        leavePane() {
            this.$refs.list.querySelector(`[data-cat="${this.active}"]`)?.focus();
        },
        hoverOpen(e) {
            if (e.pointerType !== 'mouse') return;
            clearTimeout(this.timer);
            if (this.open) return;
            this.timer = setTimeout(() => {
                this.open = true;
                this.pinned = false;
            }, 120);
        },
        hoverClose(e) {
            if (e.pointerType !== 'mouse') return;
            clearTimeout(this.timer);
            if (this.pinned) return;
            this.timer = setTimeout(() => {
                this.open = false;
            }, 200);
        },
        toggle() {
            clearTimeout(this.timer);
            if (this.open && this.pinned) return this.close();
            this.open = true;
            this.pinned = true;
        },
        focusFirst() {
            this.open = true;
            this.pinned = true;
            this.$nextTick(() => (this.$refs.list.querySelector(`[data-cat="${this.active}"]`) ?? this.rows()[0])?.focus());
        },
        focusOut(e) {
            if (e.relatedTarget && !this.$root.contains(e.relatedTarget)) this.close();
        },
        close() {
            clearTimeout(this.timer);
            clearTimeout(this.catTimer);
            const hadFocus = this.$root.contains(document.activeElement) && document.activeElement !== this.$refs.trigger;
            this.open = false;
            this.pinned = false;
            if (hadFocus) this.$refs.trigger.focus({ preventScroll: true });
        },
    }));
});

// Remembers what opened a modal so x-modal can return focus to it on close
// (QA N3-07). Clicks inside a menu are skipped: the item is removed with the
// menu, so the menu's trigger, clicked just before, stays the activator.
document.addEventListener(
    'click',
    (e) => {
        if (e.target.closest('[role="menu"]')) return;
        const activator = e.target.closest('button, a, [tabindex]');
        if (activator) window.ribbonLastActivator = activator;
    },
    true,
);

// A Livewire action can remove or disable the focused control (row delete,
// wire:loading.attr="disabled"), which drops keyboard users back to <body>.
// Put focus back on that control when it survives, else on the open dialog,
// else on <main> (QA N4-12). The control is tracked by focusin because
// wire:loading has already blurred it by the time the commit hook runs; a
// pointer press clears it, so clicking empty space isn't undone by a later commit.
let lastFocused = null;
document.addEventListener('focusin', (e) => (lastFocused = e.target));
document.addEventListener('pointerdown', () => (lastFocused = null), true);

document.addEventListener('livewire:init', () => {
    window.Livewire.hook('commit', ({ succeed }) => {
        const before = lastFocused;
        if (!before) return;

        succeed(() => {
            // After the morph, wire:loading cleanup and x-modal's own focus return.
            setTimeout(() => {
                if (document.activeElement !== document.body) return;
                // The shell's closed nav drawer is also aria-modal, so require visibility.
                const dialog = [...document.querySelectorAll('[aria-modal="true"]')].find((d) => d.getClientRects().length);
                const target =
                    before.isConnected && !before.disabled
                        ? before
                        : (dialog?.querySelector('button, a, input, select, textarea') ?? document.getElementById('main'));
                target?.focus({ preventScroll: true });
            }, 50);
        });
    });
});

// PHP silently discards a file above its upload limit, and Livewire then never
// reports finish or error, leaving "Uploading..." on forever (QA N5-02). Refuse
// such a file before it is sent. The limit comes from <x-upload-limit>.
const uploadLimit = () => {
    const meta = document.querySelector('meta[name="upload-limit"]');
    return meta ? { bytes: Number(meta.content), message: meta.dataset.message } : null;
};

document.addEventListener(
    'change',
    (e) => {
        const input = e.target;
        if (!(input instanceof HTMLInputElement) || input.type !== 'file') return;

        input.parentElement?.querySelector('[data-upload-limit-error]')?.remove();

        const limit = uploadLimit();
        if (!limit || ![...(input.files ?? [])].some((file) => file.size > limit.bytes)) return;

        // Capture phase: Livewire's own listener on the input never sees this.
        e.stopImmediatePropagation();
        input.value = '';

        const error = document.createElement('p');
        error.dataset.uploadLimitError = '';
        error.setAttribute('role', 'alert');
        error.className = 'mt-1 text-xs text-danger-600';
        error.textContent = limit.message;
        input.after(error);
    },
    true,
);
