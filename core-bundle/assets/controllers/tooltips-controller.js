import { computePosition, flip, offset, shift } from '@floating-ui/dom';
import { Controller } from '@hotwired/stimulus';

function positionAt(element, clientX, clientY) {
    const anchor = {
        getBoundingClientRect: () => new DOMRect(clientX, clientY, 0, 0),
    };

    computePosition(anchor, element, {
        placement: 'bottom-start',
        middleware: [offset(18), flip(), shift({ padding: 10 })],
    }).then(({ x, y }) => {
        Object.assign(element.style, {
            left: `${x}px`,
            top: `${y}px`,
        });
    });
}

export default class extends Controller {
    #timer = null;
    #current = null;
    #pointer = null;
    #targetSelector;
    #contentTargetSelector;

    static targets = ['tooltip', 'content', 'popup', 'popupContent'];

    initialize() {
        this.#contentTargetSelector = `[data-${this.identifier}-target~="content"]`;
        this.#targetSelector = `[data-${this.identifier}-target~="tooltip"], ${this.#contentTargetSelector}`;
    }

    disconnect() {
        this.hide();
    }

    tooltipTargetDisconnected(el) {
        if (el === this.#current) {
            this.hide();
        }
    }

    contentTargetDisconnected(el) {
        if (el === this.#current) {
            this.hide();
        }
    }

    show(event) {
        // Bail on touch devices
        if ('touch' === event.pointerType) return;

        const el = event.target instanceof Element ? event.target.closest(this.#targetSelector) : null;

        if (!el || el === this.#current) {
            return;
        }

        this.hide();

        if (!this.#updateContent(el)) {
            return;
        }

        this.#migrateElementTitle(el, true);
        this.#current = el;

        this.#pointer = { x: event.clientX, y: event.clientY };

        this.#timer = setTimeout(() => {
            this.#positionTooltip();
            this.popupTarget.style.display = 'block';
            this.#current.setAttribute('aria-describedby', this.popupTarget.id);
        }, 1000);
    }

    setPosition(event) {
        if ('touch' === event.pointerType) return;

        if (!this.#current) {
            this.show(event);

            return;
        }

        this.#pointer = { x: event.clientX, y: event.clientY };

        if (this.popupTarget.style.display === 'block') {
            this.#positionTooltip();
        }
    }

    hide(event = null) {
        if (this.#current === null) {
            return;
        }

        // Ignore pointerout events that only move within the current element
        if (event?.type === 'pointerout' && this.#current.contains(event.relatedTarget)) {
            return;
        }

        clearTimeout(this.#timer);
        this.#migrateElementTitle(this.#current, false);
        this.#current.removeAttribute('aria-describedby');
        this.#current = null;
        this.popupTarget.style.display = 'none';
    }

    #positionTooltip() {
        positionAt(this.popupTarget, this.#pointer.x, this.#pointer.y);
    }

    #updateContent(el) {
        if (el.matches(this.#contentTargetSelector)) {
            this.popupContentTarget.innerHTML = el.innerHTML;

            return this.popupContentTarget.textContent.trim() !== '';
        }

        const text = this.#contentFor(el);
        this.popupContentTarget.textContent = text;

        return text !== '';
    }

    #contentFor(el) {
        return (
            el.getAttribute('data-tooltip') ??
            el.getAttribute('aria-label') ??
            el.getAttribute('title') ??
            el.querySelector('img[alt]')?.getAttribute('alt') ??
            (el instanceof HTMLImageElement ? el.getAttribute('alt') : null) ??
            ''
        );
    }

    #migrateElementTitle(el, setTitle) {
        if (setTitle && el.hasAttribute('title')) {
            el.setAttribute('data-original-title', el.getAttribute('title'));
            el.removeAttribute('title');
        } else if (!setTitle && el.hasAttribute('data-original-title')) {
            el.setAttribute('title', el.getAttribute('data-original-title'));
            el.removeAttribute('data-original-title');
        }
    }
}
