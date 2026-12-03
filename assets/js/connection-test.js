addEventListener('input', clearDropboxConnectionResult);
addEventListener('change', clearDropboxConnectionResult);

function clearDropboxConnectionResult(event) {
    const result = document.getElementById('dropboxConnectionResult');

    if (result && event.target.name?.startsWith('Settings[')) {
        result.replaceChildren();
    }
}
