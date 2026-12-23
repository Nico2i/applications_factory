// Listes de connexions et de serveurs : ajout depuis le prototype Symfony, retrait.
document.querySelectorAll('[data-collection]').forEach((list) => {
    let index = list.children.length;
    list.closest('section').querySelector('[data-add]').addEventListener('click', () => {
        const holder = document.createElement('div');
        holder.innerHTML = list.dataset.prototype.replaceAll('__name__', String(index++));
        const item = holder.firstElementChild;
        list.append(item);
        refresh();
        item.querySelector('input, select')?.focus();
    });
    list.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove]')) {
            event.target.closest('.item').remove();
        }
    });
});

// Champs qui dépendent d'un autre choix.
function refresh() {
    document.querySelectorAll('[data-show-when]').forEach((block) => {
        const [name, expected] = block.dataset.showWhen.split(/=(?=[^=]*$)/);
        const inputs = [...document.getElementsByName(name)];
        block.hidden = !inputs.some((input) => input.checked && input.value === expected);
    });
    document.querySelectorAll('[data-connection]').forEach((item) => {
        const sqlite = item.querySelector('select[name$="[driver]"]').value === 'sqlite';
        item.querySelectorAll('[data-server-only]').forEach((block) => { block.hidden = sqlite; });
    });
}
document.addEventListener('change', refresh);
refresh();

// L'identifiant suit le nom tant qu'il n'a pas été saisi à la main.
const nameInput = document.getElementById('project_name');
const slugInput = document.getElementById('project_slug');
if (nameInput && slugInput && !slugInput.disabled) {
    const slugify = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^[^a-z]+|-+$/g, '').slice(0, 60).replace(/-+$/, '');
    let linked = slugInput.value === '' || slugInput.value === slugify(nameInput.value);
    nameInput.addEventListener('input', () => { if (linked) slugInput.value = slugify(nameInput.value); });
    slugInput.addEventListener('input', () => { linked = slugInput.value === ''; });
}

const groups = document.getElementById('gitlab-groups');
if (groups?.dataset.url) {
    fetch(groups.dataset.url).then((r) => r.json()).then((paths) => {
        groups.append(...paths.map((path) => Object.assign(document.createElement('option'), { value: path })));
    }).catch(() => {});
}

document.addEventListener('submit', (event) => {
    const message = event.target.dataset.confirm;
    if (message && !window.confirm(message)) event.preventDefault();
});

// Suivi de la génération.
const log = document.getElementById('log');
if (log) log.scrollTop = log.scrollHeight;
const steps = document.querySelector('[data-poll]');
if (steps) {
    const labels = { todo: 'À faire', running: 'En cours', done: 'Fait', failed: 'Échec' };
    const poll = async () => {
        try {
            const response = await fetch(steps.dataset.poll, { headers: { Accept: 'application/json' }, redirect: 'error' });
            const run = await response.json();
            if (run.finished || run.status !== steps.dataset.status) {
                location.reload();
                return;
            }
            run.steps.forEach((status, i) => {
                steps.children[i].className = status;
                steps.children[i].querySelector('em').textContent = labels[status];
            });
            if (log.textContent !== run.log) {
                const following = log.scrollTop + log.clientHeight >= log.scrollHeight - 20;
                log.textContent = run.log;
                if (following) log.scrollTop = log.scrollHeight;
            }
        } catch { /* coupure passagère : nouvel essai au prochain passage */ }
        setTimeout(poll, 2000);
    };
    setTimeout(poll, 1000);
}
