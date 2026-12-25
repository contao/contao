export function open({ url, ...options }) {
    const parentModal = window.frameElement?.closest('[data-controller~="contao--modal"]');
    const target = parentModal?.ownerDocument ?? document;

    if (url) {
        options.url = new URL(url, document.baseURI).href;
    }

    target.dispatchEvent(new CustomEvent('contao--modal:open', { detail: options }));
}
