import { Controller } from '@hotwired/stimulus';
import { addFilePicker } from '../modules/file-picker';

export default class extends Controller {
    #editorId = null;

    connect() {
        // Work around a bug in Safari where the transition to a new context
        // causes disconnect() to be called before connect(). If the element ID
        // is identical - which is the case when saving a record - this messes
        // up the initialization of the editor. To prevent this, we delay the
        // execution until the call stack has been cleared and all microtasks,
        // i.e. disconnect() calls, have been executed.
        queueMicrotask(() => this.#doConnect());
    }

    disconnect() {
        // Fall back to element ID to remove the HugeRTE instance, as the async
        // editorId may still be null before HugeRTE is initialized (see #10051)
        const id = this.#editorId ?? this.element.id;
        hugerte?.get(id)?.remove();
    }

    beforeCache() {
        // Destroy HugeRTE before Turbo caches the page. It will be recreated
        // when the connect() call happens on the restored page.
        this.disconnect();

        // Remove the controller attribute. They will be re-added in the init
        // script of the be_tinyMCE.html.twig template.
        this.element.removeAttribute('data-controller');
    }

    leave(event) {
        const editor = hugerte?.get(this.#editorId);

        if (!editor || !Object.hasOwn(editor.plugins, 'autosave') || editor.isNotDirty) {
            return;
        }

        // Trigger a beforeunload event like when navigating away to capture the HugeRTE autosave message
        const delegate = document.createEvent('BeforeUnloadEvent');
        delegate.initEvent('beforeunload', false, true);

        if (!window.dispatchEvent(delegate) && !confirm(delegate.returnValue)) {
            event.preventDefault();
        }
    }

    #doConnect() {
        if (!this.element.hugerteConfig) {
            if (window.console) {
                console.error(
                    'No HugeRTE config was attached to the DOM element, expected an expando property called "hugerteConfig".',
                    this.element,
                );
            }

            return;
        }

        const config = this.element.hugerteConfig;
        config.target = this.element;
        addFilePicker(config);

        hugerte?.init(config).then((editors) => {
            const editor = editors[0] ?? null;
            this.#editorId = editor?.id;

            // Allow others to listen on the input event of the underlying textarea
            editor?.on('keyup', () => {
                const before = this.element.textContent;
                const after = editor.getContent();

                if (before !== after) {
                    this.element.textContent = editor.getContent();
                    this.element.dispatchEvent(new Event('input'));
                }
            });

            // Fire a custom event when the editor finished initializing.
            this.dispatch('editor-loaded', { detail: { content: editor } });
        });
    }
}
