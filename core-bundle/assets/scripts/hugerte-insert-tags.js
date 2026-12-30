import { findSuggestions, isInsideTag } from '../modules/insert-tag-suggestions';

const createItem = ({ label, snippet }) => ({
    type: 'cardmenuitem',
    value: snippet,
    label,
    items: [
        { type: 'cardtext', text: label },
        { type: 'cardtext', text: snippet, classes: ['tox-collection__item-accessory'] },
    ],
});

const addMenu = (editor, title, groups, insert) => {
    const names = groups.map(({ label, tags }, index) => {
        const name = `contao_insert_tags_${index}`;

        editor.ui.registry.addNestedMenuItem(name, {
            text: label,
            getSubmenuItems: () =>
                tags.map((tag) => ({ type: 'menuitem', text: tag.label, onAction: () => insert(tag.snippet) })),
        });

        return name;
    });

    const menu = { ...editor.options.get('menu'), contao_insert_tags: { title, items: names.join(' ') } };
    editor.options.set('menu', menu);
};

const stopPropagation = (event) => event.stopPropagation();

const addAutocompleter = (editor, groups, insert) => {
    editor.ui.registry.addAutocompleter('contao_insert_tags', {
        trigger: '{{',
        minChars: 0,
        columns: 1,
        matches: ({ endContainer, endOffset }) => !isInsideTag(endContainer.textContent.slice(endOffset)),
        fetch: async (query) =>
            findSuggestions(groups, query).flatMap(({ label, tags }) => [
                { type: 'separator', text: label },
                ...tags.map(createItem),
            ]),
        onAction: (api, range, snippet) => {
            editor.selection.setRng(range);
            insert(snippet);
            api.hide();
        },
    });

    const scrollToActive = () => {
        const item = document.querySelector('.tox-autocompleter .tox-collection__item--active');

        if (!item) {
            return;
        }

        const menu = item.closest('[role="menu"]');
        menu.addEventListener('mouseover', stopPropagation, true);
        menu.addEventListener('mousemove', () => menu.removeEventListener('mouseover', stopPropagation, true), {
            once: true,
        });

        item.scrollIntoView({ block: 'nearest' });
    };

    editor.on('keydown', () => requestAnimationFrame(scrollToActive), true);
};

window.hugerte?.PluginManager.add('contao_insert_tags', (editor) => {
    editor.options.register('insert_tag_suggestions', { processor: 'object', default: { title: '', groups: [] } });

    const { title, groups } = editor.options.get('insert_tag_suggestions');
    const insert = (snippet) => editor.insertContent(snippet.replace('*', '{$caret}').replaceAll('*', ''));

    addMenu(editor, title, groups, insert);
    addAutocompleter(editor, groups, insert);
});
