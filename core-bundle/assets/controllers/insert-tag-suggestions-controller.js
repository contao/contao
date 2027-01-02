import { Controller } from '@hotwired/stimulus';
import { findSuggestions, isInsideTag } from '../modules/insert-tag-suggestions';

export default class extends Controller {
    #groups = null;
    #field = null;
    #active = null;

    static targets = ['list', 'groupTemplate', 'optionTemplate'];

    static values = {
        url: String,
    };

    beforeCache() {
        this.close();
    }

    async suggest({ currentTarget }) {
        this.#field = currentTarget;

        if (null === this.#query) {
            this.close();
            return;
        }

        this.#groups ??= fetch(this.urlValue).then((response) => response.json());
        const allGroups = await this.#groups;

        // The user might have moved on
        const isEditing = null !== this.#query && document.activeElement === this.#field;
        const groups = isEditing ? findSuggestions(allGroups, this.#query) : [];

        if (!groups.length) {
            this.close();
            return;
        }

        this.listTarget.replaceChildren(...groups.map((group) => this.#createGroup(group)));

        if (!this.#active) {
            this.listTarget.showPopover({ source: this.#field });
        }

        this.#activate(this.#options[0]);
        this.listTarget.scrollTop = 0;
    }

    navigate(event) {
        const { key, isComposing, shiftKey, altKey, ctrlKey, metaKey } = event;

        if (!this.#active || isComposing || shiftKey || altKey || ctrlKey || metaKey) {
            return;
        }

        const actions = {
            ArrowDown: () => this.#move(1),
            ArrowUp: () => this.#move(-1),
            Enter: () => this.#insert(this.#active),
            Tab: () => this.#insert(this.#active),
            Escape: () => this.close(),
        };

        if (actions[key]) {
            event.preventDefault();
            actions[key]();
        }
    }

    choose(event) {
        event.preventDefault();

        const option = event.target.closest('[role="option"]');

        if (option && 0 === event.button) {
            this.#insert(option);
        }
    }

    close() {
        if (this.#active) {
            this.#activate(null);
            this.listTarget.hidePopover();
        }
    }

    #createGroup({ label, tags }) {
        const group = this.groupTemplateTarget.content.firstElementChild.cloneNode(true);
        group.ariaLabel = label;
        group.append(...tags.map((tag) => this.#createOption(tag)));

        return group;
    }

    #createOption({ snippet, label }) {
        const option = this.optionTemplateTarget.content.firstElementChild.cloneNode(true);
        option.dataset.snippet = snippet;
        option.querySelector('.suggestion-label').textContent = label;
        option.querySelector('.suggestion-snippet').textContent = snippet;

        return option;
    }

    #move(step) {
        const options = this.#options;
        this.#activate(options.at((options.indexOf(this.#active) + step) % options.length));
        this.#active.scrollIntoView({ block: 'nearest' });
    }

    #activate(option) {
        this.#active?.removeAttribute('aria-selected');
        option?.setAttribute('aria-selected', 'true');
        this.#field.ariaControlsElements = option && [this.listTarget];
        this.#field.ariaActiveDescendantElement = option;
        this.#active = option;
    }

    #insert({ dataset: { snippet } }) {
        const end = this.#field.selectionStart;
        const start = end - this.#query.length - 2;
        const caret = start + `${snippet}*`.indexOf('*');

        this.close();
        this.#field.setSelectionRange(start, end);
        document.execCommand('insertText', false, snippet.replaceAll('*', ''));
        this.#field.setSelectionRange(caret, caret);
    }

    get #options() {
        return [...this.listTarget.querySelectorAll('[role="option"]')];
    }

    get #query() {
        const { value, selectionStart, selectionEnd } = this.#field;

        if (selectionStart !== selectionEnd || isInsideTag(value.slice(selectionStart))) {
            return null;
        }

        return value.slice(0, selectionStart).match(/{{([^{}]*)$/)?.[1] ?? null;
    }
}
