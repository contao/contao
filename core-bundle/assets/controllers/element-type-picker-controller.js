import { computePosition, flip, offset, shift } from '@floating-ui/dom';
import { Controller } from '@hotwired/stimulus';

const defaultFavorites = ['text', 'headline', 'image'];

export default class extends Controller {
    #trigger = null;

    static targets = ['dialog', 'form', 'frame', 'input', 'favorites', 'type', 'favorite', 'preview'];

    static values = {
        storageKey: String,
        select: String,
        url: String,
    };

    connect() {
        if (this.hasSelectValue) {
            this.element.hidden = false;
        }
    }

    beforeCache() {
        // Close the dialog before Turbo caches the page
        this.close();
    }

    favoritesTargetConnected() {
        this.#update();
    }

    open(event) {
        const { target: form, submitter } = event;
        const { searchParams } = new URL(form.action);

        if (form === this.formTarget || searchParams.get('act') !== 'create') {
            return;
        }

        event.preventDefault();

        this.formTarget.action = form.action;
        this.#loadTypes(searchParams);
        this.#open(submitter);
        this.dispatch('open');
    }

    openField({ currentTarget }) {
        this.#open(currentTarget);
    }

    close() {
        this.dialogTarget.close();
    }

    dismiss({ target }) {
        if (target === this.dialogTarget) {
            this.close();
        }
    }

    choose({ currentTarget: { value } }) {
        this.close();

        // The button submits the form if there is no select menu
        if (this.hasSelectValue) {
            this.#select.value = value;
            this.#select.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    filter() {
        const term = this.#normalize(this.inputTarget.value);

        for (const type of this.typeTargets) {
            type.parentElement.hidden = !this.#normalize(type.textContent).includes(term);
        }

        this.previewTarget.hidden = true;
    }

    moveFocus({ key }) {
        const types = this.typeTargets.filter((type) => type.checkVisibility());
        const current = types.findIndex((type) => type.parentElement.contains(document.activeElement));

        types.at((current + (key === 'ArrowUp' ? -1 : 1)) % types.length)?.focus();
    }

    toggleFavorite({ currentTarget, currentTarget: { value } }) {
        const favorites = this.#favorites;

        this.#favorites = favorites.includes(value)
            ? favorites.filter((type) => type !== value)
            : [...favorites, value];
        this.#updateFavorites();

        if (!currentTarget.isConnected) {
            this.favoriteTargets.find((favorite) => favorite.value === value).focus({ preventScroll: true });
        }
    }

    showPreview({ currentTarget }) {
        const container = this.previewTarget;
        const template = currentTarget.parentElement.querySelector('template');

        container.replaceChildren();

        const event = this.dispatch('preview', {
            target: currentTarget,
            detail: { type: currentTarget.value, container },
            cancelable: true,
        });

        if (!event.defaultPrevented && template) {
            container.append(template.content.cloneNode(true));
        }

        container.hidden = !container.hasChildNodes();

        this.#setPosition(this.dialogTarget, container, 'right-start', [offset(6), flip({ padding: 6 })]);
    }

    place() {
        if (this.dialogTarget.open) {
            const [placement, ...fallbackPlacements] = this.hasSelectValue
                ? ['bottom-start', 'top-start']
                : ['bottom-end', 'top-end', 'left-start'];

            if (this.hasSelectValue) {
                this.dialogTarget.style.setProperty('--width', `${this.#trigger.offsetWidth}px`);
            }

            this.#setPosition(this.#trigger, this.dialogTarget, placement, [
                offset(12),
                flip({ crossAxis: false, fallbackPlacements, padding: 12 }),
                shift({ crossAxis: true, padding: 12 }),
            ]);
        }
    }

    #open(trigger) {
        // The operations menu is already closed at this point
        this.#trigger = trigger.checkVisibility({ visibilityProperty: true })
            ? trigger
            : trigger.closest('.operations-menu-container').firstElementChild;

        // The dialog returns the focus to this element
        this.#trigger.focus({ preventScroll: true });

        // The page scrolls to the search field when the dialog opens
        const { scrollY } = window;
        this.dialogTarget.showModal();
        window.scrollTo({ top: scrollY, behavior: 'instant' });

        this.place();

        this.inputTarget.value = '';
        this.frameTarget.parentElement.scrollTop = 0;
        this.#update();
    }

    #loadTypes(searchParams) {
        const url = new URL(this.urlValue, document.baseURI);

        // The new element gets a different parent
        if (searchParams.get('mode') === '3') {
            url.searchParams.set('ptable', searchParams.get('ptable'));
            url.searchParams.set('pid', searchParams.get('pid'));
        }

        if (new URL(this.frameTarget.src, document.baseURI).href !== url.href) {
            this.frameTarget.replaceChildren();
            this.frameTarget.src = url.href;
        }
    }

    #update() {
        if (!this.hasFavoritesTarget) {
            return;
        }

        this.#updateFavorites();
        this.filter();

        this.#scrollToCurrent();
    }

    #scrollToCurrent() {
        const current = this.typeTargets.findLast((type) => type.ariaCurrent === 'true');

        if (!current) {
            return;
        }

        // Unlike scrollIntoView(), this does not scroll the page
        const list = this.frameTarget.parentElement;
        const { top, height } = current.getBoundingClientRect();
        list.scrollTop += top - list.getBoundingClientRect().top - (list.clientHeight - height) / 2;
    }

    #updateFavorites() {
        const favorites = this.#favorites;

        this.favoritesTarget.replaceChildren();
        this.favoritesTarget.append(
            ...this.typeTargets
                .filter(({ value }) => favorites.includes(value))
                .map((type) => type.parentElement.cloneNode(true)),
        );

        for (const favorite of this.favoriteTargets) {
            favorite.setAttribute('aria-pressed', String(favorites.includes(favorite.value)));
        }

        for (const type of this.typeTargets) {
            type.setAttribute('aria-current', String(type.value === this.#select?.value));
        }
    }

    async #setPosition(reference, element, placement, middleware) {
        const { x, y } = await computePosition(reference, element, { placement, middleware });

        element.style.setProperty('--left', `${x}px`);
        element.style.setProperty('--top', `${y}px`);
    }

    #normalize(value) {
        return value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().trim();
    }

    get #favorites() {
        return JSON.parse(localStorage.getItem(this.storageKeyValue)) ?? defaultFavorites;
    }

    set #favorites(favorites) {
        localStorage.setItem(this.storageKeyValue, JSON.stringify(favorites));
    }

    get #select() {
        return document.getElementById(this.selectValue);
    }
}
