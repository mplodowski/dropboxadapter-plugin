addEventListener('input', clearDropboxResults);
addEventListener('change', clearDropboxResults);
addEventListener('input', toggleDropboxAuthorizeButton);
addEventListener('click', openDropboxAuthorization);

function clearDropboxResults(event) {
    if (event.target.name?.startsWith('Settings[') || event.target.name === 'dropbox_code') {
        document.getElementById('dropboxConnectionResult')?.replaceChildren();
        document.getElementById('dropboxConnectResult')?.replaceChildren();
    }
}

function toggleDropboxAuthorizeButton(event) {
    if (event.target.name === 'Settings[app_key]') {
        document.querySelector('[data-dropbox-authorize]').disabled = event.target.value.trim() === '';
    }
}

function openDropboxAuthorization(event) {
    if (!event.target.closest('[data-dropbox-authorize]')) {
        return;
    }

    const url = new URL('https://www.dropbox.com/oauth2/authorize');

    url.search = new URLSearchParams({
        client_id: document.querySelector('[name="Settings[app_key]"]').value.trim(),
        response_type: 'code',
        token_access_type: 'offline',
    });

    open(url, '_blank', 'noopener');
}
