(() => {
    'use strict';
    function setup() {
        const rows = document.getElementById('waic-rows');
        if (!rows) return;
        const template = document.getElementById('waic-template');
        const status = document.getElementById('waic-status');
        const add = document.getElementById('waic-add');
        let index = rows.children.length;
        let mediaFrame, mediaRow, mediaTrigger;
        const update = () => {
            document.getElementById('waic-slide-count').value = String(rows.children.length);
            [...rows.children].forEach((row, i) => {
                row.querySelector('.waic-up').disabled = i === 0;
                row.querySelector('.waic-down').disabled = i === rows.children.length - 1;
            });
        };
        add.addEventListener('click', () => {
            const holder = document.createElement('div');
            holder.innerHTML = template.innerHTML.replaceAll('__INDEX__', String(index++));
            rows.append(holder.firstElementChild);
            status.textContent = waicLabels.added;
            update();
            rows.lastElementChild.querySelector('.waic-media').focus();
        });
        rows.addEventListener('click', event => {
            const row = event.target.closest('.waic-row');
            if (!row) return;
            if (event.target.closest('.waic-remove')) {
                row.remove(); status.textContent = waicLabels.changed; update(); add.focus();
            }
            if (event.target.closest('.waic-up') && row.previousElementSibling) {
                rows.insertBefore(row, row.previousElementSibling);
                status.textContent = waicLabels.changed; update(); row.querySelector('.waic-media').focus();
            }
            if (event.target.closest('.waic-down') && row.nextElementSibling) {
                rows.insertBefore(row.nextElementSibling, row);
                status.textContent = waicLabels.changed; update(); row.querySelector('.waic-media').focus();
            }
            if (event.target.closest('.waic-media')) {
                mediaRow = row; mediaTrigger = event.target.closest('.waic-media');
                if (!mediaFrame) {
                    mediaFrame = wp.media({title:waicLabels.choose,multiple:false,library:{type:'image'},button:{text:waicLabels.use}});
                    mediaFrame.on('open', () => {
                        const selection = mediaFrame.state().get('selection'); selection.reset();
                        const current = Number(mediaRow.querySelector('.waic-image-id').value);
                        if (current) selection.add(wp.media.attachment(current));
                    });
                    mediaFrame.on('select', () => {
                        const selected = mediaFrame.state().get('selection').first();
                        if (!selected || !mediaRow.isConnected) return;
                        const file = selected.toJSON();
                        mediaRow.querySelector('.waic-image-id').value = String(file.id);
                        const image = document.createElement('img');
                        image.src = file.sizes?.thumbnail?.url || file.url; image.alt = file.alt || '';
                        mediaRow.querySelector('.waic-preview').replaceChildren(image);
                        status.textContent = waicLabels.changed;
                    });
                    mediaFrame.on('close', () => { if (mediaTrigger.isConnected) mediaTrigger.focus(); });
                }
                mediaFrame.open();
            }
        });
        update();
    }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', setup, {once:true});
    else setup();
})();
