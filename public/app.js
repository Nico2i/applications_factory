const $ = (selector, root = document) => root.querySelector(selector);
const $$ = (selector, root = document) => [...root.querySelectorAll(selector)];

// --- Sous-menu repliable -------------------------------------------------
const small = window.matchMedia('(max-width: 60rem)');
const toggle = $('[data-toggle-submenu]');
if (toggle) {
    const root = document.documentElement;
    const isOpen = () => (small.matches ? root.classList.contains('submenu-open') : !root.classList.contains('submenu-closed'));
    const announce = () => toggle.setAttribute('aria-expanded', String(isOpen()));
    toggle.addEventListener('click', () => {
        if (small.matches) {
            root.classList.toggle('submenu-open');
        } else {
            root.classList.toggle('submenu-closed');
            try { localStorage.setItem('submenu', isOpen() ? 'open' : 'closed'); } catch { /* préférence non gardée */ }
        }
        announce();
    });
    $('#submenu').addEventListener('click', (event) => {
        if (event.target.closest('a')) { root.classList.remove('submenu-open'); announce(); }
    });
    small.addEventListener('change', announce);
    announce();
}

// --- Champs dépendant d'un autre choix -----------------------------------
function refresh() {
    $$('[data-show-when]').forEach((block) => {
        const [name, expected] = block.dataset.showWhen.split(/=(?=[^=]*$)/);
        block.hidden = ![...document.getElementsByName(name)].some((input) => input.checked && input.value === expected);
    });
    $$('[data-connection]').forEach((item) => {
        const sqlite = $('select[name$="[driver]"]', item).value === 'sqlite';
        $$('[data-server-only]', item).forEach((block) => { block.hidden = sqlite; });
    });
}
document.addEventListener('change', refresh);
refresh();

// --- Listes de connexions et de serveurs ---------------------------------
$$('[data-collection]').forEach((list) => {
    let index = list.children.length;
    $('[data-add]', list.closest('section')).addEventListener('click', () => {
        const holder = document.createElement('div');
        holder.innerHTML = list.dataset.prototype.replaceAll('__name__', String(index++));
        const item = holder.firstElementChild;
        list.append(item);
        refresh();
        $('input, select', item)?.focus();
    });
    list.addEventListener('click', (event) => {
        if (event.target.closest('[data-remove]')) {
            event.target.closest('.item').remove();
            $('[data-add]', list.closest('section')).focus();
        }
    });
});

// --- L'identifiant suit le nom tant qu'il n'a pas été saisi à la main ----
const nameInput = $('#project_name');
const slugInput = $('#project_slug');
if (nameInput && slugInput && !slugInput.disabled) {
    const slugify = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^[^a-z]+|-+$/g, '').slice(0, 60).replace(/-+$/, '');
    let linked = slugInput.value === '' || slugInput.value === slugify(nameInput.value);
    nameInput.addEventListener('input', () => { if (linked) slugInput.value = slugify(nameInput.value); });
    slugInput.addEventListener('input', () => { linked = slugInput.value === ''; });
}

const groups = $('#gitlab-groups');
if (groups?.dataset.url) {
    fetch(groups.dataset.url).then((r) => r.json()).then((paths) => {
        groups.append(...paths.map((path) => Object.assign(document.createElement('option'), { value: path })));
    }).catch(() => {});
}

// --- Assistant de création -----------------------------------------------
const wizard = $('[data-wizard]');
if (wizard) {
    const steps = $$('.step', wizard);
    const links = $$('[data-wizard-menu] a');
    const last = steps.length - 1;
    const seen = new Set();
    const editing = wizard.dataset.wizard === 'edit';
    let current = -1;

    // Une étape masquée ne peut pas afficher de message : on ne contrôle que ce qui est visible.
    const invalid = (step) => $$('input, select, textarea', step).find((field) => !field.closest('[hidden]') && !field.checkValidity());

    const mark = () => steps.forEach((step, i) => {
        const wrong = $('.error', step) !== null;
        const complete = seen.has(i) && i !== current && !wrong && !invalid(step);
        links[i].classList.toggle('wrong', wrong);
        links[i].classList.toggle('complete', complete);
        $('.state', links[i]).textContent = wrong ? 'à corriger' : (complete ? 'fait' : '');
    });

    const show = (index, focus = true) => {
        if (current >= 0) seen.add(current);
        current = index;
        steps.forEach((step, i) => step.classList.toggle('current', i === index));
        links.forEach((link, i) => (i === index ? link.setAttribute('aria-current', 'step') : link.removeAttribute('aria-current')));
        $('.progress progress').value = index + 1;
        $('[data-progress]').textContent = `Étape ${index + 1} sur ${steps.length}`;
        $('[data-previous]').hidden = index === 0;
        $('[data-next]').hidden = index === last;
        $$('[data-final]').forEach((button) => { button.hidden = index !== last && !(editing && button.name === 'save'); });
        if (index === last) summarize();
        mark();
        if (focus) { window.scrollTo(0, 0); $('h1', steps[index]).focus({ preventScroll: true }); }
    };
    const fromHash = () => steps.findIndex((step) => `#${step.id}` === location.hash);
    // Passer par l'adresse garde le bouton « Précédent » du navigateur utilisable.
    const go = (index) => { if (index !== current) location.hash = steps[index].id; };
    window.addEventListener('hashchange', () => show(Math.max(0, fromHash())));

    const next = () => {
        const field = invalid(steps[current]);
        if (field) field.reportValidity(); else go(current + 1);
    };
    $('[data-next]').addEventListener('click', next);
    $('[data-previous]').addEventListener('click', () => go(current - 1));
    wizard.addEventListener('keydown', (event) => {
        // « Entrée » passe à l'étape suivante au lieu d'enregistrer un projet incomplet.
        if (event.key === 'Enter' && event.target.matches('input') && current !== last) { event.preventDefault(); next(); }
    });
    wizard.addEventListener('submit', (event) => {
        const index = steps.findIndex(invalid);
        if (index < 0) return;
        event.preventDefault();
        go(index);
        setTimeout(() => invalid(steps[index])?.reportValidity(), 80);
    });

    const element = (tag, text, className) => Object.assign(document.createElement(tag), { textContent: text ?? '', className: className ?? '' });
    const fieldValue = (field) => {
        if (field.type === 'password') return field.value ? 'renseigné' : (field.placeholder || '');
        if (field.type === 'checkbox') return field.checked ? 'oui' : '';
        return field.tagName === 'SELECT' ? (field.value ? field.selectedOptions[0].textContent.trim() : '') : field.value.trim();
    };
    const describe = (root) => {
        const list = document.createElement('dl');
        const add = (label, value) => { if (value) list.append(element('dt', label), element('dd', value)); };
        $$('.choices, .field', root).filter((node) => !node.closest('[hidden]') && !node.parentElement.closest('.field')).forEach((node) => {
            if (node.matches('.choices')) {
                const chosen = $$('.choice', node).filter((choice) => $('input', choice).checked).map((choice) => $('strong', choice).textContent);
                add(node.closest('[data-summary]').dataset.summary, chosen.join(', ') || 'Aucun');
            } else {
                add($('label', node).textContent.trim(), fieldValue($('input, select, textarea', node)));
            }
        });
        return list;
    };
    const summarize = () => {
        $('[data-summary-target]').replaceChildren(...steps.slice(0, last).map((step, i) => {
            const card = element('article', '', 'panel');
            const head = element('header');
            const edit = element('button', 'Modifier', 'btn quiet');
            edit.type = 'button';
            edit.setAttribute('aria-label', `Modifier : ${$('span', links[i]).textContent}`);
            edit.addEventListener('click', () => go(i));
            head.append(element('h2', $('span', links[i]).textContent), edit);
            const items = $$('.item', step);
            const parts = items.length ? items.map(describe) : [describe(step)];
            const filled = parts.filter((part) => part.children.length);
            card.append(head, ...(filled.length ? filled : [element('p', 'Rien de prévu.', 'note')]));
            return card;
        }));
    };

    const firstError = steps.findIndex((step) => $('.error', step));
    if (firstError >= 0) steps.forEach((_, i) => seen.add(i));
    show(firstError >= 0 ? firstError : Math.max(0, fromHash()), false);
    // L'adresse suit l'étape ouverte, sinon un lien vers l'étape déjà affichée dans l'adresse resterait sans effet.
    history.replaceState(null, '', `#${steps[current].id}`);
    wizard.action = location.pathname;
}

// --- Recherche dans les cartes -------------------------------------------
$('[data-filter]')?.addEventListener('input', (event) => {
    const plain = (text) => text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
    const words = plain(event.target.value).split(/\s+/);
    const cards = $$(event.target.dataset.filter);
    cards.forEach((card) => { card.hidden = !words.every((word) => plain(card.textContent).includes(word)); });
    $('[data-no-result]').hidden = cards.some((card) => !card.hidden);
});

// --- Confirmation, attente et copie --------------------------------------
const dialog = $('#confirm');
document.addEventListener('submit', (event) => {
    const form = event.target;
    if (event.defaultPrevented) return;
    if (form.dataset.confirm && !form.dataset.confirmed) {
        event.preventDefault();
        $('#confirm-text').textContent = form.dataset.confirm;
        dialog.returnValue = '';
        dialog.onclose = () => { if (dialog.returnValue === 'yes') { form.dataset.confirmed = '1'; form.requestSubmit(); } };
        dialog.showModal();
        return;
    }
    const button = event.submitter ?? $('button', form);
    if (button) {
        if (form.dataset.busy) button.lastChild.textContent = form.dataset.busy;
        // Après l'envoi, sinon la valeur du bouton ne partirait pas avec le formulaire.
        setTimeout(() => { button.disabled = true; button.classList.add('busy'); });
    }
});
window.addEventListener('pageshow', (event) => { if (event.persisted) location.reload(); });
dialog?.addEventListener('click', (event) => { if (event.target.value) dialog.close(event.target.value); });

$$('[data-copy]').forEach((button) => button.addEventListener('click', async () => {
    const source = document.getElementById(button.dataset.copy);
    try {
        await navigator.clipboard.writeText(source.textContent);
        $('span', button).textContent = 'Copié';
    } catch {
        getSelection().selectAllChildren(source);
        $('span', button).textContent = 'Faites Ctrl+C';
    }
}));

// --- Suivi de la génération ----------------------------------------------
const log = $('#log');
if (log) log.scrollTop = log.scrollHeight;
const run = $('[data-poll]');
if (run) {
    const labels = { todo: 'À faire', running: 'En cours', done: 'Fait', failed: 'Échec' };
    const poll = async () => {
        try {
            const response = await fetch(run.dataset.poll, { headers: { Accept: 'application/json' }, redirect: 'error' });
            const state = await response.json();
            if (state.finished || state.status !== run.dataset.status) {
                location.reload();
                return;
            }
            state.steps.forEach((status, i) => {
                run.children[i].className = status;
                $('em', run.children[i]).textContent = labels[status];
            });
            const done = state.steps.filter((status) => status === 'done').length;
            $('progress.run').value = done;
            $('[data-count]').textContent = `${done} / ${state.steps.length}`;
            if (log.textContent !== state.log) {
                const following = log.scrollTop + log.clientHeight >= log.scrollHeight - 20;
                log.textContent = state.log;
                if (following) log.scrollTop = log.scrollHeight;
            }
        } catch { /* coupure passagère : nouvel essai au prochain passage */ }
        setTimeout(poll, 2000);
    };
    setTimeout(poll, 1000);
}
