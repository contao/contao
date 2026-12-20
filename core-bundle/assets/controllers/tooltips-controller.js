import { Controller } from '@hotwired/stimulus';

export default class TooltipsController extends Controller {
    #tooltip = null;
    #timer = null;
    #current = null;
    #show;
    #hide;

    static defaultOptionsMap = {
        'a img[alt]:not([alt=""])': { x: -9, y: 30 },
        '.sgallery img[alt]': { x: 0, y: 75 },
        'p.tl_tip': { x: 0, y: 23, useContent: true },
        '#home[title]': { x: 6, y: 42 },
        'header .badge-title': { x: 6, y: 25, useContent: true },
        '#tmenu a[title]': { x: 0, y: 42 },
        '#tmenu button[title]': { x: 0, y: 42 },
        'a[title][class^="group-"]': { x: -6, y: 27 },
        'a[title].navigation': { x: 25, y: 32 },
        'img[title].gimage': { x: -9, y: 60 },
        'img[title]:not(.gimage)': { x: -9, y: 30 },
        'a[title].picker-wizard': { x: -4, y: 30 },
        'button img[alt]:not([alt=""])': { x: -9, y: 30 },
        '.tl_panel button[title]': { x: 0, y: 36 },
        '.jump-target-scroll button[title]': { x: -4, y: 36 },
        'button[title].unselectable': { x: -4, y: 20 },
        'button[title]:not(.unselectable)': { x: -9, y: 30 },
        'a[title]:not(.picker-wizard)': { x: -9, y: 30 },
        'input[title]': { x: -9, y: 30 },
        'time[title]': { x: -9, y: 26 },
        'span[title]': { x: -9, y: 26 },
        'label.mw_enable': { x: -9, y: 30, useContent: true },
    };

    initialize() {
        this.#show = this.#handleShow.bind(this);
        this.#hide = this.#handleHide.bind(this);
    }

    /**
     * There is one controller handling multiple tooltip targets. The tooltip
     * DOM element is shared across targets.
     */
    connect() {
        this.#tooltip = document.body.querySelector('body > div[role="tooltip"]') ?? this.#createTipContainer();

        this.element.addEventListener('pointerover', this.#show);
        this.element.addEventListener('pointerout', this.#hide);
        this.element.addEventListener('click', this.#hide, true);
        this.element.addEventListener('click', this.#show);
    }

    disconnect() {
        this.element.removeEventListener('pointerover', this.#show);
        this.element.removeEventListener('pointerout', this.#hide);
        this.element.removeEventListener('click', this.#hide, true);
        this.element.removeEventListener('click', this.#show);

        this.#tooltip.remove();
    }

    tooltipTargetDisconnected(el) {
        if (el === this.#current) {
            this.#hide();
        }
    }

    #handleShow(event) {
        // Bail on keyboard input and touch devices
        if (!event.pointerType || 'touch' === event.pointerType) return;

        const el =
            event.target instanceof Element
                ? event.target.closest(`[data-${this.identifier}-target~="tooltip"]`)
                : null;

        if (!el || el === this.#current) {
            return;
        }

        this.#current = el;
        this.#showTooltip(el, 1000);
    }

    #handleHide(event = null) {
        if (this.#current === null) {
            return;
        }

        // Ignore pointerout events that only move within the current target
        if (event?.type === 'pointerout' && this.#current.contains(event.relatedTarget)) {
            return;
        }

        this.#hideTooltip(this.#current);
        this.#current = null;
    }

    #createTipContainer() {
        const tooltip = document.createElement('div');
        tooltip.setAttribute('role', 'tooltip');
        tooltip.id = 'tooltip';
        tooltip.classList.add('tip');
        tooltip.style.position = 'absolute';
        tooltip.style.display = 'none';

        document.body.appendChild(tooltip);

        return tooltip;
    }

    #showTooltip(el, delay = 0) {
        const options = this.#getOptionsForElement(el);
        let text;

        if (options.useContent) {
            text = el.innerHTML;
        } else if (el instanceof HTMLImageElement) {
            text = el.getAttribute('alt');
            text = text?.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
        } else {
            text = el.getAttribute('title');
            el.setAttribute('data-original-title', text);
            el.removeAttribute('title');
            text = text?.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;').replace(/'/g, '&apos;');
        }

        if (!text) {
            return;
        }

        clearTimeout(this.#timer);
        this.#tooltip.style.willChange = 'display,contents';

        this.#timer = setTimeout(() => {
            const position = el.getBoundingClientRect();
            const rtl = getComputedStyle(el).direction === 'rtl';
            const clientWidth = document.documentElement.clientWidth;

            if ((rtl && position.x < 200) || (!rtl && position.x < clientWidth - 200)) {
                this.#tooltip.style.left = `${window.scrollX + position.left + options.x}px`;
                this.#tooltip.style.right = 'auto';
                this.#tooltip.classList.remove('tip--rtl');
            } else {
                this.#tooltip.style.left = 'auto';
                this.#tooltip.style.right = `${clientWidth - window.scrollX - position.right + options.x}px`;
                this.#tooltip.classList.add('tip--rtl');
            }

            this.#tooltip.innerHTML = `<div>${text}</div>`;
            this.#tooltip.style.top = `${window.scrollY + position.top + options.y}px`;
            this.#tooltip.style.display = 'block';
            this.#tooltip.style.willChange = 'auto';
            el.setAttribute('aria-describedby', 'tooltip');
        }, delay);
    }

    #hideTooltip(el, delay = 0) {
        if (el.hasAttribute('data-original-title')) {
            if (!el.hasAttribute('title')) {
                el.setAttribute('title', el.getAttribute('data-original-title'));
            }

            el.removeAttribute('data-original-title');
        }

        el.removeAttribute('aria-describedby');
        clearTimeout(this.#timer);
        this.#tooltip.style.willChange = 'auto';

        if (this.#tooltip.style.display === 'block') {
            this.#tooltip.style.willChange = 'display';
            this.#timer = setTimeout(() => {
                this.#tooltip.style.display = 'none';
                this.#tooltip.style.willChange = 'auto';
            }, delay);
        }
    }

    #getOptionsForElement(el) {
        for (const [criteria, defaultOptions] of Object.entries(TooltipsController.defaultOptionsMap)) {
            if (el.matches(criteria)) {
                return defaultOptions;
            }
        }

        return { x: -9, y: 30 };
    }

    /**
     * Migrate legacy targets to proper controller targets.
     */
    static afterLoad(identifier) {
        const targetAttribute = `data-${identifier}-target`;
        const targetSelector = Object.keys(TooltipsController.defaultOptionsMap).join(',');
        const pendingNodes = new Set();
        let flushQueued = false;

        const migrateTarget = (el) => {
            if (!el.hasAttribute(targetAttribute)) {
                el.setAttribute(targetAttribute, 'tooltip');
            }
        };

        const migrateTargets = (el) => {
            if (el.matches(targetSelector)) {
                migrateTarget(el);
            }

            for (const target of el.querySelectorAll(targetSelector)) {
                migrateTarget(target);
            }
        };

        const flushPendingNodes = () => {
            flushQueued = false;

            for (const node of pendingNodes) {
                migrateTargets(node);
            }

            pendingNodes.clear();
        };

        const queueMigrateTargets = (node) => {
            pendingNodes.add(node);

            if (flushQueued) {
                return;
            }

            flushQueued = true;
            requestAnimationFrame(flushPendingNodes);
        };

        new MutationObserver((mutationsList) => {
            for (const mutation of mutationsList) {
                if (mutation.type !== 'childList') {
                    continue;
                }

                for (const node of mutation.addedNodes) {
                    if (!(node instanceof HTMLElement)) {
                        continue;
                    }

                    queueMigrateTargets(node);
                }
            }
        }).observe(document, {
            childList: true,
            subtree: true,
        });

        // Initially migrate all targets that are already in the DOM
        for (const el of document.querySelectorAll(targetSelector)) {
            migrateTarget(el);
        }
    }
}
