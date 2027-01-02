import { Controller } from '@hotwired/stimulus';
import { addFilePicker } from '../modules/file-picker';

export default class extends Controller {
    #editors = new WeakMap();
    #initializations = new WeakMap();
    #activeTarget = null;

    static targets = ['editor'];

    disconnect() {
        for (const el of this.editorTargets) {
            this.#remove(el);
        }
    }

    editorTargetDisconnected(el) {
        this.#remove(el);
    }

    activate({ currentTarget }) {
        this.#activeTarget = currentTarget;
        const editor = this.#editors.get(currentTarget);

        // Still initializing or already editing
        if (null === editor || this.#isEditing(currentTarget)) {
            return;
        }

        // Offset of the clicked text
        const offset = this.#getCaretOffset(currentTarget);

        // Blur due to the link prevent handling
        document.activeElement?.blur();

        if (editor) {
            editor.show();
            this.#focus(editor, offset);
            return;
        }

        this.#init(currentTarget, offset);
    }

    click(event) {
        if (this.#isEditing(event.currentTarget) || !event.target.closest('a')) {
            return;
        }

        // Prevent hyperlinks opening when not in edit mode
        event.preventDefault();

        if ('pointerdown' === event.type) {
            event.currentTarget.focus();
        }
    }

    navigate(event) {
        // Let the HugeRTE autocompleter through
        if (event.currentTarget.hasAttribute('aria-owns')) {
            if ('Tab' === event.key) {
                this.#editors.get(event.currentTarget).execCommand('mceAutocompleterClose');
            }

            return;
        }

        const el = event.currentTarget;

        if ('Escape' === event.key) {
            event.preventDefault();
            el.blur();
            return;
        }

        // Leave selections and shortcuts to the browser
        if (!event.key.startsWith('Arrow') || event.shiftKey || event.altKey || event.ctrlKey || event.metaKey) {
            return;
        }

        const caret = this.#getCaretPosition(this.#editors.get(el));

        if (!caret) {
            return;
        }

        // Let table wizard move to the cell
        const detail = { key: event.key, ...caret };

        if (this.dispatch('navigate', { target: el, detail, cancelable: true }).defaultPrevented) {
            event.preventDefault();
        }
    }

    // Updates a cell after its input or textarea has been changed
    update({ target }) {
        const el = target.nextElementSibling;

        if (!this.editorTargets.includes(el)) {
            return;
        }

        const editor = this.#editors.get(el);

        if (!editor) {
            this.#reset(el, target.value);
            return;
        }

        // Do not move the selection as input or textarea might have been updated by a blur of this editor
        if (editor.getContent() !== target.value) {
            editor.setContent(target.value, { no_selection: true });
            editor.setDirty(false);
        }
    }

    #init(el, offset) {
        const config = this.element.inlineRteConfig;

        if (!config) {
            console.error(
                'No HugeRTE config was attached to the DOM element (expando "inlineRteConfig").',
                this.element,
            );
            return;
        }

        addFilePicker(config);

        // Initialize map
        this.#editors.set(el, null);

        const activeElement = document.activeElement;
        const initialization = Promise.resolve().then(() =>
            hugerte.init({ ...config, target: el, setup: (editor) => this.#setup(editor) }),
        );

        this.#initializations.set(el, initialization);

        initialization
            .then((editors) => {
                const editor = editors[0] ?? null;

                if (this.#initializations.get(el) !== initialization || !this.element.contains(el)) {
                    editor?.remove();
                    return;
                }

                this.#initializations.delete(el);

                if (!editor) {
                    this.#editors.delete(el);
                    return;
                }

                this.#editors.set(el, editor);

                if (
                    this.#activeTarget === el &&
                    (document.activeElement === activeElement || el.contains(document.activeElement))
                ) {
                    this.#focus(editor, offset);
                } else {
                    editor.hide();
                }
            })
            .catch((error) => {
                if (this.#initializations.get(el) === initialization) {
                    this.#initializations.delete(el);
                    this.#editors.delete(el);
                }

                console.error('Could not initialize the inline editor.', error);
            });
    }

    #remove(el) {
        if (this.#activeTarget === el) {
            this.#activeTarget = null;
        }

        const editor = this.#editors.get(el);
        this.#editors.delete(el);
        this.#initializations.delete(el);
        editor?.remove();
        el.removeAttribute('aria-owns');
    }

    #setup(editor) {
        editor.on('focus', () => window.dispatchEvent(new Event('store-scroll-offset')));
        editor.on('SaveContent', () => this.#commit(editor));

        // Hide instead of removing as reinit during focus event crashes HugeRTE
        editor.on('blur', () => {
            // Keep when HugeRTE dialog is open, the Contao picker blurs the editor
            if (document.querySelector('.tox-dialog')) {
                return;
            }

            this.#commit(editor);
            editor.hide();
        });
    }

    #isEditing(el) {
        const editor = this.#editors.get(el);

        return !!editor && !editor.hidden;
    }

    #getCaretPosition(editor) {
        if (!editor?.selection.isCollapsed()) {
            return null;
        }

        const body = editor.getBody();
        const caret = editor.selection.getRng();

        const hasContent = (node) =>
            Node.TEXT_NODE === node.nodeType
                ? node.length > 0
                : Node.ELEMENT_NODE === node.nodeType && !node.hasAttribute('data-mce-bogus');

        const isAtBoundary = (end) => {
            let node = caret.startContainer;
            const offset = caret.startOffset;

            if (Node.TEXT_NODE === node.nodeType) {
                if (offset !== (end ? node.length : 0)) {
                    return false;
                }
            } else {
                const children = Array.from(node.childNodes);

                if ((end ? children.slice(offset) : children.slice(0, offset)).some(hasContent)) {
                    return false;
                }
            }

            while (node !== body) {
                let sibling = end ? node.nextSibling : node.previousSibling;

                while (sibling) {
                    if (hasContent(sibling)) {
                        return false;
                    }

                    sibling = end ? sibling.nextSibling : sibling.previousSibling;
                }

                node = node.parentNode;
            }

            return true;
        };

        return { atStart: isAtBoundary(false), atEnd: isAtBoundary(true) };
    }

    #commit(editor) {
        // Only edited cells are written back to make sure HugeRTE does not rewrite unedited cells
        if (!editor.isDirty()) {
            return;
        }

        const textarea = editor.targetElm.previousElementSibling;
        textarea.value = editor.getContent();
        textarea.dispatchEvent(new Event('input', { bubbles: true }));
        editor.setDirty(false);
    }

    // Reset HugeRTE specific content (e.g. cloned or duplicated elements)
    #reset(el, content) {
        for (const name of ['id', 'contenteditable', 'spellcheck', 'aria-owns', 'aria-activedescendant']) {
            el.removeAttribute(name);
        }

        for (const name of [...el.classList]) {
            if (name.startsWith('mce-')) {
                el.classList.remove(name);
            }
        }

        el.innerHTML = content;
    }

    #focus(editor, offset) {
        const walker = document.createTreeWalker(editor.getBody(), NodeFilter.SHOW_TEXT);
        let node;

        while ((node = walker.nextNode()) && offset > node.length) {
            offset -= node.length;
        }

        if (node) {
            editor.selection.setCursorLocation(node, offset);
        } else {
            editor.selection.select(editor.getBody(), true);
            editor.selection.collapse(false);
        }

        editor.focus();
    }

    #getCaretOffset(el) {
        const selection = window.getSelection();

        if (!selection?.rangeCount || !el.contains(selection.anchorNode)) {
            return 0;
        }

        const range = document.createRange();
        range.selectNodeContents(el);
        range.setEnd(selection.anchorNode, selection.anchorOffset);

        return range.toString().length;
    }
}
