export async function request(url, { params, method = params ? 'POST' : 'GET', followRedirects = true } = {}) {
    const response = await fetch(url, {
        method,
        headers: {
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: params && new URLSearchParams(params),
    });

    const location = response.headers.get('X-Ajax-Location');

    if (location && (followRedirects || 401 === response.status)) {
        window.location.replace(location);
        return null;
    }

    return response;
}
