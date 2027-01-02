import { Controller } from '@hotwired/stimulus';
import Sortable from 'sortablejs';
import { expandOnHover } from '../modules/hover-expand';
import * as Message from '../modules/message';

export default class extends Controller {
    static values = {
        parentMode: {
            type: Boolean,
            default: false,
        },
        requestToken: String,
        handle: String,
        draggable: String,
        group: String,
        swapThreshold: {
            type: Number,
            default: 0.65,
        },
        confirmUrl: String,
        errorMessage: String,
    };

    static targets = ['primaryHandle', 'fallbackHandle', 'toggle'];

    connect() {
        // Avoid duplicate if instance still exists (see disconnect())
        if (this.sortable) {
            return;
        }

        const options = {
            animation: 100,
            swapThreshold: this.swapThresholdValue,
            onSort: (event) => {
                this.#onSorted(event.item, event);
            },
            onStart: (event) => this.#rememberOrigin(event.item),
            onMove: (event) => this.#onMove(event),
            onChange: (event) => this.#updateLevel(event.item),
            onEnd: (event) => {
                expandOnHover();
                this.#highlight();
                this.#updateLevel(event.item);
            },
        };

        if (this.hasHandleValue) {
            options.handle = this.handleValue;
        }

        if (this.hasDraggableValue) {
            options.draggable = this.draggableValue;
        }

        if (this.hasGroupValue) {
            options.group = this.groupValue;
        }

        this.sortable = new Sortable(this.element, options);
    }

    /**
     * @deprecated Deprecated since Contao 5.7, to be removed in Contao 7.
     */
    fallbackHandleTargetConnected(el) {
        // No need to remove the class if a primaryHandleTarget exists (see #8859)
        if (this.hasPrimaryHandleTarget) {
            return;
        }

        // Backwards compatibility for parent mode, will unhide the operation that is not inside the operations menu
        if (!el.closest('.operations-menu')) {
            el.classList.remove('hidden');
        }
    }

    disconnect() {
        // Keep the Sortable instance if the element has only been moved in the DOM (e.g. as part of a dragged item)
        if (this.element.isConnected && this.element.matches(`[data-controller~="${this.identifier}"]`)) {
            return;
        }

        expandOnHover();
        this.sortable?.destroy();
        this.sortable = undefined;
    }

    move(event) {
        const up = event.code === 'ArrowUp' || event.keyCode === 38;
        const down = event.code === 'ArrowDown' || event.keyCode === 40;

        if (!up && !down) {
            return;
        }

        event.preventDefault();

        const item = this.#getItem(event.target);
        const items = Array.from(this.element.children).filter((el) => this.sortable.closest(el) === el);
        const index = items.indexOf(item);

        if (index === -1 || items.length < 2) {
            return;
        }

        this.#rememberOrigin(item);

        if (up) {
            if (items[index - 1]) {
                items[index - 1].before(item);
            } else {
                items.at(-1).after(item);
            }
        } else {
            if (items[index + 1]) {
                items[index + 1].after(item);
            } else {
                items[0].before(item);
            }
        }

        this.#onSorted(item);
        event.target.focus();
    }

    /**
     * Sortable reorders on "dragenter" and "dragover", so both have to update invertSwap. Stimulus only invokes the
     * innermost list, so the outer lists do not reset the hover timer.
     */
    dragOver(event) {
        const dragged = Sortable.dragged;
        const toggle = this.toggleTargets.find((el) => this.#getItem(el).contains(event.target));

        // Only swap at the edges of rows with children and keep the middle for expanding them
        this.sortable.options.invertSwap = !!toggle;

        // Leaf records can expand root pages as well, otherwise their subpages could not be reached
        const canExpand =
            dragged &&
            !this.#isRootPage(dragged) &&
            !dragged.contains(toggle) &&
            toggle?.matches(':not(.foldable--open, .foldable--loading)');

        expandOnHover(canExpand ? toggle : null);
    }

    dragLeave(event) {
        // event.relatedTarget is always null before Safari 26.5, which only restarts the timer (see https://webkit.org/b/66547)
        if (!this.element.contains(event.relatedTarget)) {
            expandOnHover();
        }
    }

    #updateWrapperLevel() {
        const divs = this.element.querySelectorAll('li > div:first-child');
        let wrapLevel = 0;

        for (let i = 0; i < divs.length; i++) {
            if (divs[i].classList.contains('wrapper_stop') && wrapLevel > 0) {
                wrapLevel--;
            }

            divs[i].className = divs[i].className.replace(/(^|\s)indent[^\s]*/g, '');

            if (wrapLevel > 0) {
                divs[i].classList.add('indent');
                divs[i].classList.add(`indent_${wrapLevel}`);
            }

            if (divs[i].classList.contains('wrapper_start')) {
                wrapLevel++;
            }

            divs[i].classList.remove('indent_first');
            divs[i].classList.remove('indent_last');

            if (divs[i - 1] && divs[i - 1].classList.contains('wrapper_start')) {
                divs[i].classList.add('indent_first');
            }

            if (divs[i + 1] && divs[i + 1].classList.contains('wrapper_stop')) {
                divs[i].classList.add('indent_last');
            }
        }
    }

    #updateParentSorting(el) {
        const origin = el.sortableOrigin;

        this.#updateLevel(el);

        // Do not treat top nodes as siblings (e.g. page tree top node)
        const previous = el.previousElementSibling?.dataset.id ? el.previousElementSibling : null;

        const url = new URL(window.location.href);

        url.searchParams.set('rt', this.requestTokenValue);
        url.searchParams.set('act', 'cut');
        url.searchParams.set('id', el.dataset.id);

        if (previous) {
            url.searchParams.set('pid', previous.dataset.id);
            url.searchParams.set('mode', 1);
        } else {
            // Record dropped into another list
            url.searchParams.set('pid', el.parentNode.dataset.id);
            url.searchParams.set('mode', 2);
        }

        fetch(url, {
            headers: { 'X-Requested-With': 'XMLHttpRequest' },
        })
            .then((response) => {
                const redirect = response.headers.get('X-Ajax-Location');

                // A successful cut redirects back, an invalid request token to the confirm page
                if (
                    !redirect ||
                    new URL(redirect, window.location.href).pathname ===
                        new URL(this.confirmUrlValue, window.location.href).pathname
                ) {
                    throw new Error(response.statusText);
                }
            })
            .catch(() => this.#restoreOrigin(el, origin));
    }

    // Stored on the element, because the drop target can be a different controller instance
    #rememberOrigin(el) {
        el.sortableOrigin = { parent: el.parentNode, next: el.nextSibling };
    }

    #restoreOrigin(el, origin) {
        const { parent, next } = origin;

        parent.insertBefore(el, next);
        this.#updateLevel(el);
        this.#updateWrapperLevel();

        Message.error(this.errorMessageValue);
    }

    #getLevel(el) {
        let level = 0;

        for (let list = el.parentNode; list; list = list.parentElement?.closest('ul[data-id]')) {
            level++;
        }

        return level;
    }

    #previewLevel(el) {
        const label = el.querySelector(':scope > .tl_folder > .tl_left, :scope > .tl_file > .tl_left');

        label?.style.setProperty('--level', String(this.#getLevel(el) - (label.querySelector('a.foldable') ? 1 : 0)));
    }

    #updateLevel(el) {
        this.#previewLevel(el);

        for (const child of el.querySelectorAll('li[data-id]')) {
            this.#previewLevel(child);
        }
    }

    #onMove(event) {
        // The rules below only apply to nested lists
        if (!this.hasGroupValue) {
            return true;
        }

        // Prevent dragging into the subtree
        if (event.dragged.contains(event.to)) {
            return false;
        }

        const draggingRootPage = this.#isRootPage(event.dragged);

        // Do not sort root items into subtrees
        if (draggingRootPage && event.to.dataset.id !== '0') {
            return false;
        }

        // Do not sort normal items into the root (only root items allowed)
        if (!draggingRootPage && event.to.dataset.id === '0') {
            return false;
        }

        const targetOwner = event.to.closest('li[data-id]');

        // Do not allow leaf records (MODE_TREE_EXTENDED) to be sorted into root pages
        if (event.dragged.hasAttribute('data-leaf-record') && targetOwner?.hasAttribute('data-root-page')) {
            return false;
        }

        this.#highlight(targetOwner);

        return true;
    }

    #highlight(el = null) {
        document.querySelector('.tl_folder_dropping')?.classList.remove('tl_folder_dropping');
        el?.querySelector(':scope > .tl_folder, :scope > .tl_file')?.classList.add('tl_folder_dropping');
    }

    #getItem(el) {
        if (!el.parentNode || el.parentNode === this.element) {
            return el;
        }

        return this.#getItem(el.parentNode);
    }

    #onSorted(item, event) {
        // Only dispatch sorting update on the target
        if (event && event.to !== this.element) {
            return;
        }

        this.dispatch('update', { target: item });

        if (this.parentModeValue) {
            this.#updateWrapperLevel(item);
            this.#updateParentSorting(item);
        }
    }

    #isRootPage(el) {
        return el.hasAttribute('data-root-page');
    }
}
