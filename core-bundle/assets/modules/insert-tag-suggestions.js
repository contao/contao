export const findSuggestions = (groups, query) => {
    const search = query.toLowerCase();

    const filter = (matches) =>
        groups
            .map(({ label, tags }) => ({ label, tags: tags.filter((tag) => matches(tag, label)) }))
            .filter(({ tags }) => tags.length);

    const suggestions = filter(({ name }) => name.toLowerCase().startsWith(search));

    return suggestions.length
        ? suggestions
        : filter(({ name, label }, group) => `${name} ${label} ${group}`.toLowerCase().includes(search));
};

export const isInsideTag = (textAfter) => /^[^{}]*}}/.test(textAfter);

export const formatSnippet = (snippet) => snippet.replaceAll('*', '…');
