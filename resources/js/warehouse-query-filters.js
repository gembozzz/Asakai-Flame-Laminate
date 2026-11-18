export function withPageFilters(url) {
    const query = window.location.search.replace(/^\?/, '');
    if (!query) return url;

    return `${url}${url.includes('?') ? '&' : '?'}${query}`;
}

export function pageFilterParams(keys) {
    const current = new URLSearchParams(window.location.search);
    const filters = new URLSearchParams();

    keys.forEach((key) => {
        current.getAll(key).forEach((value) => filters.append(key, value));
    });

    return filters;
}

export function buildFilterUrl(url, keys, overrides = {}) {
    const filters = pageFilterParams(keys);
    Object.entries(overrides).forEach(([key, value]) => {
        if (value !== null && value !== undefined && value !== '') {
            filters.set(key, String(value));
        }
    });
    const query = filters.toString();

    return query ? `${url}?${query}` : url;
}
