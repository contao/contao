let current = null;
let timer;

export function expandOnHover(toggle = null) {
    if (toggle === current) {
        return;
    }

    clearTimeout(timer);
    current = toggle;

    if (toggle) {
        timer = setTimeout(() => toggle.click(), 1000);
    }
}
