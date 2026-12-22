const $ = selector => document.querySelector(selector);
const paths={
Dashboard:'M3 3h7v7H3zM14 3h7v7h-7zM3 14h7v7H3zM14 14h7v7h-7z',
Products:'M12 2 3 7v10l9 5 9-5V7zM3 7l9 5 9-5M12 12v10M7.5 4.5l9 5',
Orders:'M4 7h16l1 14H3zM9 10V6a3 3 0 0 1 6 0v4',
Revenue:'M3 18 10 11l4 4 7-9M15 6h6v6',
Livesets:'M3 9v6m4-10v14m5-17v20m5-16v12m4-9v6',
calendar:'M4 5h16v16H4zM4 10h16M8 3v4m8-4v4',
Audios:'M9 17V5l12-2v12M9 17a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0M21 15a3.5 3 0 1 1-7 0 3.5 3 0 1 1 7 0',
panel:'M3 4h18v16H3zM9 4v16',next:'M9 6l6 6-6 6',down:'M6 9l6 6 6-6',close:'M6 6l12 12M18 6 6 18',plus:'M5 12h14M12 5v14',arrow:'M4 12h16m-6-6 6 6-6 6',search:'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0m-2 5 6 6'}
const icon=k=>`<svg aria-hidden="true" viewBox="0 0 24 24"><path d="${paths[k]}"/></svg>`
document.querySelectorAll('[data-i]').forEach(e=>e.tagName==='I'?e.outerHTML=icon(e.dataset.i):e.innerHTML=icon(e.dataset.i))
const mobile = matchMedia('(max-width:900px)');
function syncNav() {
    const open = document.body.classList.contains('open');
    $('#menu').setAttribute('aria-expanded', mobile.matches ? open : !document.body.classList.contains('closed'));
    $('main').inert = mobile.matches && open;
}
function toggleNav() {
    document.body.classList.toggle(mobile.matches ? 'open' : 'closed');
    syncNav();
    if (mobile.matches) {
        const target = document.body.classList.contains('open') ? $('.mobile') : $('#menu');
        target.focus();
    }
}
mobile.onchange = () => {
    document.body.classList.remove('open');
    syncNav();
};
syncNav();

const drawer = $('#drawer');
const search = $('#search');
const query = $('#query');
const results = $('#results');

document.addEventListener('keydown', event => {
    if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
        event.preventDefault();
        if (!$('dialog[open]') && !$('main').inert) search.showModal();
    }
    if (event.key === 'Escape' && document.body.classList.contains('open')) toggleNav();
});

document.addEventListener('click', async event => {
    const target = event.target;
    if (target.matches('dialog')) {
        const box = target.getBoundingClientRect();
        if (event.clientX < box.left || event.clientX > box.right ||
            event.clientY < box.top || event.clientY > box.bottom) target.close();
    }
    const button = target.closest('button');
    if (button) {
        const data = button.dataset;
        if ('close' in data) button.closest('dialog').close();
        if (data.open) document.getElementById(data.open).showModal();
        if (data.delete) {
            $('#target-name').textContent = data.name;
            $('#confirm form').action = data.delete;
            $('#confirm').showModal();
        }
        if (data.update) {
            $('#status form').action = data.update;
            $('#status select').value = data.stage;
            $('#status').showModal();
        }
        return;
    }
    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
    const link = target.closest('a') || target.closest('tbody tr')?.querySelector('a');
    if (!link) return;
    if (!link.hasAttribute('data-order')) {
        if (!target.closest('a')) location.assign(link.href);
        return;
    }
    event.preventDefault();
    if (search.open) search.close();
    drawer.textContent = 'Loading order…';
    drawer.showModal();
    const controller = new AbortController();
    drawer.addEventListener('close', () => controller.abort(), {once:true});
    try {
        const response = await fetch(link.href, {
            signal:controller.signal, cache:'no-store',
            headers:{'X-Requested-With':'XMLHttpRequest'}
        });
        if (!response.ok || response.redirected) throw new Error();
        const html = await response.text();
        if (controller.signal.aborted) return;
        drawer.innerHTML = html;
        drawer.scrollTop = 0;
        drawer.querySelector('[data-close]').focus();
    } catch (error) {
        if (!controller.signal.aborted) location.assign(link.href);
    }
});

let timer, pending;
query.addEventListener('input', () => {
    clearTimeout(timer);
    pending?.abort();
    const term = query.value.trim();
    results.replaceChildren();
    if (term.length < 2) return;
    timer = setTimeout(async () => {
        pending = new AbortController();
        try {
            const response = await fetch(query.dataset.url + '?q=' + encodeURIComponent(term), {
                signal:pending.signal,headers:{Accept:'application/json'}
            });
            if (!response.ok) throw new Error();
            const items = await response.json();
            if (!items.length) results.textContent = 'No results found.';
            for (const item of items) {
                const link = document.createElement('a');
                link.className = 'row bar';
                link.href = item.url;
                link.textContent = item.name;
                if (item.type === 'orders') link.dataset.order = '';
                const label = document.createElement('small');
                label.textContent = item.type;
                link.append(label);
                results.append(link);
            }
        } catch (error) {
            if (error.name !== 'AbortError') results.textContent = 'Search unavailable. Please retry.';
        }
    },250);
});
$('#order-filters')?.addEventListener('change', event => {
    if (event.target.matches('select')) event.currentTarget.requestSubmit();
});
$('#order-filters input[type=search]')?.addEventListener('search', event => {
    if (!event.target.value) event.target.form.requestSubmit();
});

function catalog() {
    const body = $('#catalog tbody');
    const rows = [...body.rows];
    const filter = $('#filter');
    const find = $('#find');
    const sort = $('#sort');
    const controls = $('.pager .flex');
    const size = 8;
    for (const value of new Set(rows.map(row=>row.dataset.group))) {
        if (value) filter.add(new Option(value, value));
    }
    function render(page = 1) {
        const term = find.value.trim().toLowerCase();
        const matching = rows.filter(row =>
            (!filter.value || row.dataset.group === filter.value) &&
            row.textContent.toLowerCase().includes(term)
        );
        if (sort.selectedIndex === 1) matching.reverse();
        if (sort.selectedIndex === 2) matching.sort((a,b)=>a.dataset.name.localeCompare(b.dataset.name));
        const start = (page - 1) * size;
        body.replaceChildren(...matching.slice(start,start + size));
        const total = matching.length;
        $('#catalog table').hidden = !total;
        $('#catalog .empty').hidden = !!total;
        $('.pager').hidden = !total;
        $('.pager small').textContent = (start + 1) + '–' + Math.min(total,start + size) + ' of ' + total;
        controls.replaceChildren();
        const pages = Math.ceil(total / size);
        if (pages < 2) return;
        for (let n = Math.max(1,page-2); n <= Math.min(page+2,pages); n++) {
            const button = document.createElement('button');
            button.textContent = n;
            if (n === page) button.setAttribute('aria-current','page');
            button.onclick = () => {render(n); window.scrollTo(0,0)};
            controls.append(button);
        }
    }
    find.oninput = sort.onchange = filter.onchange = () => render();
    render();
}
if ($('#catalog')) catalog();

$('.editor input[name=image]')?.addEventListener('change', event => {
    const file = event.target.files[0];
    if (!file) return;
    const cover = $('#cover');
    if (cover.src.startsWith('blob:')) URL.revokeObjectURL(cover.src);
    cover.src = URL.createObjectURL(file);
    cover.hidden = false;
});
function setupTracks(input) {
    const list = $('#track-titles');
    const zone = $('#drop-tracks');
    const selected = [];

    function refresh() {
        const files = new DataTransfer();
        list.replaceChildren();
        selected.forEach(({file, title}, index) => {
            files.items.add(file);
            const row = document.createElement('div');
            row.className = 'bar';
            const label = document.createElement('label');
            label.textContent = 'Track ' + (index + 1);
            title.name = 'track_titles[' + index + ']';
            label.append(title);
            const remove = document.createElement('button');
            remove.type = 'button';
            remove.className = 'btn danger';
            remove.textContent = 'Remove';
            remove.onclick = () => {
                selected.splice(index, 1);
                refresh();
            };
            row.append(label, remove);
            list.append(row);
        });
        input.files = files.files;
    }

    function add(files) {
        for (const file of files) {
            const title = document.createElement('input');
            title.value = file.name.replace(/\.[^.]+$/, '');
            selected.push({file, title});
        }
        refresh();
    }
    input.onchange = () => add(input.files);
    zone.ondragover = event => {
        event.preventDefault();
        zone.classList.add('dragging');
    };
    zone.ondragleave = () => zone.classList.remove('dragging');
    zone.ondrop = event => {
        event.preventDefault();
        zone.classList.remove('dragging');
        add(event.dataTransfer.files);
    };
}
if ($('#tracks')) setupTracks($('#tracks'));

document.querySelectorAll('[data-toggle]').forEach(toggle => {
    toggle.onchange = async () => {
        toggle.disabled = true;
        const save = $('.editor [type=submit]');
        save.disabled = true;
        try {
            const response = await fetch(toggle.dataset.toggle, {
                method:'POST', headers:{Accept:'application/json','X-CSRF-TOKEN':$('meta[name=csrf-token]').content}
            });
            if (!response.ok) throw new Error();
            toggle.checked = (await response.json())[toggle.dataset.flag];
        } catch {
            toggle.checked = !toggle.checked;
            alert('Could not update track. Refresh and try again.');
        } finally {
            toggle.disabled = false;
            save.disabled = !!$('.editor [data-toggle]:disabled');
        }
    };
});
