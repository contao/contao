import * as Modal from './modal';

export function addFilePicker(config) {
    const { file_picker_url: url } = config;

    if (!url) {
        return;
    }

    config.file_picker_callback ??= (callback, value, { filetype }) => {
        const context = 'file' === filetype ? 'link' : 'file';

        Modal.open({
            title: document.querySelector('.tox-dialog__title')?.textContent ?? '',
            url: `${url}&context=${context}&value=${encodeURIComponent(value)}`,
            list: 'tl_listing',
            callback: (_table, values) => {
                document.querySelector('.tox-dialog input')?.focus();
                callback(values.join(','));
            },
        });
    };
}
