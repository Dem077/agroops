const viewer = document.querySelector('[data-image-viewer]');
if (viewer) {
    const image = viewer.querySelector('[data-image-full]');
    const error = viewer.querySelector('[data-image-error]');
    let opener;
    document.addEventListener('click', event => {
        const link = event.target.closest('[data-image-preview]');
        if (!link || event.ctrlKey || event.metaKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        opener = link;
        error.hidden = true;
        image.alt = link.dataset.imageName || 'Shared photo';
        image.src = link.href;
        viewer.querySelector('[data-image-title]').textContent = image.alt;
        const download = viewer.querySelector('[data-image-download]');
        download.href = link.dataset.imageDownload;
        if (!viewer.open) viewer.showModal();
    });
    image.addEventListener('error', () => { error.hidden = false; });
    viewer.querySelector('[data-image-close]').addEventListener('click', () => viewer.close());
    viewer.addEventListener('click', event => { if (event.target === viewer) viewer.close(); });
    viewer.addEventListener('close', () => { image.removeAttribute('src'); opener?.focus(); });
}
