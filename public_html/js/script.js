const menu = document.getElementById('menu-knop');
const nav = document.getElementById('nav');

if (menu && nav) {
    function zetMenu(open) {
        nav.classList.toggle('open', open);
        menu.setAttribute('aria-expanded', String(open));
        menu.setAttribute('aria-label', open ? 'Menu sluiten' : 'Menu openen');
    }

    menu.addEventListener('click', () => zetMenu(menu.getAttribute('aria-expanded') === 'false'));
    document.addEventListener('keydown', event => {
        if (event.key === 'Escape' && menu.getAttribute('aria-expanded') === 'true') {
            zetMenu(false);
            menu.focus();
        }
    });
    matchMedia('(max-width: 700px)').addEventListener('change', () => zetMenu(false));
}

const notitie = document.getElementById('notitie');
const teller = document.getElementById('teller');
if (notitie && teller) {
    const tel = () => { teller.textContent = notitie.value.length + '/280'; };
    notitie.addEventListener('input', tel);
    tel();
}

for (const afbeelding of document.querySelectorAll('.game-cover img')) {
    const toonAfbeelding = () => {
        if (afbeelding.naturalWidth > 0) afbeelding.classList.add('geladen');
    };
    afbeelding.addEventListener('load', toonAfbeelding, { once: true });
    const toonReserve = () => {
        if (!afbeelding.dataset.reserve) return;
        afbeelding.src = afbeelding.dataset.reserve;
        delete afbeelding.dataset.reserve;
    };
    afbeelding.addEventListener('error', toonReserve, { once: true });
    if (afbeelding.complete) {
        if (afbeelding.naturalWidth > 0) toonAfbeelding();
        else toonReserve();
    }
}

const picker = document.getElementById('game-picker');
if (picker) {
    picker.hidden = false;
    const zoek = document.getElementById('catalogus-zoek');
    const knop = document.getElementById('catalogus-knop');
    const lijst = document.getElementById('catalogus-resultaten');
    const melding = document.getElementById('catalogus-melding');
    const cache = new Map();
    const ingevuld = new Map();
    let aanvraag;
    let timer;

    function reset() {
        clearTimeout(timer);
        aanvraag?.abort();
        lijst.hidden = true;
        lijst.replaceChildren();
        melding.textContent = '';
    }

    function platformIcoon(id) {
        const ns = 'http://www.w3.org/2000/svg';
        const svg = document.createElementNS(ns, 'svg');
        svg.classList.add('platform-icoon');
        svg.setAttribute('aria-hidden', 'true');
        const use = document.createElementNS(ns, 'use');
        use.setAttribute('href', 'platforms.svg#' + id);
        svg.append(use);
        return svg;
    }

    function toonGame(game) {
        const rij = document.createElement('li');
        const kiezen = document.createElement('button');
        kiezen.type = 'button';
        kiezen.className = 'picker-game';
        const cover = document.createElement('span');
        cover.className = 'picker-cover';
        cover.setAttribute('aria-hidden', 'true');
        cover.textContent = 'GS';
        if (game.miniatuur) {
            const img = document.createElement('img');
            img.alt = '';
            img.loading = 'lazy';
            img.referrerPolicy = 'no-referrer';
            img.addEventListener('error', () => img.remove(), { once: true });
            img.src = game.miniatuur;
            cover.append(img);
        }

        const tekst = document.createElement('span');
        const naam = document.createElement('strong');
        naam.textContent = game.naam;
        const meta = document.createElement('small');
        meta.textContent = [game.jaar, (game.platforms || [game.platform]).filter(Boolean).join(' / ')].filter(Boolean).join(' · ');
        meta.hidden = !meta.textContent;
        const iconen = { PC: 'pc', PlayStation: 'playstation', Xbox: 'xbox', Switch: 'switch' };
        const ids = (game.platforms || [game.platform]).map(platform => iconen[platform]).filter(Boolean);
        if (ids.length) meta.prepend(...ids.map(platformIcoon));
        const uitleg = document.createElement('small');
        uitleg.textContent = game.omschrijving;
        uitleg.hidden = !uitleg.textContent;
        tekst.append(naam, meta, uitleg);
        const actie = document.createElement('span');
        actie.className = 'picker-actie';
        actie.textContent = 'Kies →';
        kiezen.append(cover, tekst, actie);

        kiezen.addEventListener('click', () => {
            const velden = { naam: game.naam, afbeelding_url: game.afbeelding, releasejaar: game.jaar };
            for (const [id, waarde] of Object.entries(velden)) {
                const veld = document.getElementById(id);
                if (id !== 'naam' && veld.value && veld.value !== ingevuld.get(id)) continue;
                veld.value = waarde || '';
                ingevuld.set(id, veld.value);
            }
            const intro = document.getElementById('intro');
            if (!intro.value || intro.value === ingevuld.get('intro')) {
                intro.value = (game.intro || '').slice(0, 1000);
                document.getElementById('wikipedia_id').value = intro.value ? game.wikipedia_id || '' : '';
                ingevuld.set('intro', intro.value);
            }
            const opties = [...document.querySelectorAll('input[name="platformen[]"]')];
            const geselecteerd = opties.filter(optie => optie.checked).map(optie => optie.value).join('|');
            if (!geselecteerd || geselecteerd === ingevuld.get('platformen')) {
                for (const optie of opties) optie.checked = (game.platforms || []).includes(optie.value);
                ingevuld.set('platformen', opties.filter(optie => optie.checked).map(optie => optie.value).join('|'));
            }
            zoek.value = game.naam;
            reset();
            melding.textContent = game.naam + ' ingevuld. Controleer de gamegegevens hieronder.';
            document.getElementById('naam').focus();
        });
        rij.append(kiezen);
        return rij;
    }

    async function zoeken() {
        reset();
        const q = zoek.value.trim();
        if (q.length < 2) {
            melding.textContent = 'Typ minstens twee tekens.';
            return;
        }

        const controller = new AbortController();
        aanvraag = controller;
        const params = new URLSearchParams({ q });
        const sleutel = params.toString();
        melding.textContent = 'Zoeken…';
        try {
            let games = cache.get(sleutel);
            if (!games) {
                const antwoord = await fetch('game-zoeken.php?' + sleutel, { signal: controller.signal });
                if (!antwoord.ok) throw new Error();
                games = await antwoord.json();
                if (cache.size >= 24) cache.delete(cache.keys().next().value);
                cache.set(sleutel, games);
            }
            if (controller.signal.aborted) return;
            lijst.replaceChildren(...games.map(toonGame));
            lijst.hidden = games.length === 0;
            melding.textContent = games.length
                ? games.length + (games.length === 1 ? ' resultaat' : ' resultaten')
                : 'Geen games gevonden. Probeer een andere titel.';
        } catch {
            if (!controller.signal.aborted) melding.textContent = 'Wikipedia is tijdelijk onbereikbaar. Je kunt de gegevens zelf invullen.';
        }
    }

    knop.addEventListener('click', zoeken);
    zoek.addEventListener('input', () => {
        reset();
        if (zoek.value.trim().length >= 2) timer = setTimeout(zoeken, 500);
    });
    zoek.addEventListener('keydown', event => {
        if (event.key === 'Enter') {
            event.preventDefault();
            zoeken();
        } else if (event.key === 'ArrowDown' && !lijst.hidden) {
            event.preventDefault();
            lijst.querySelector('button')?.focus();
        }
    });
    picker.addEventListener('keydown', event => {
        if (event.target.matches('.picker-game') && ['ArrowDown', 'ArrowUp'].includes(event.key)) {
            event.preventDefault();
            const rij = event.target.closest('li');
            const naast = event.key === 'ArrowDown' ? rij.nextElementSibling : rij.previousElementSibling;
            if (naast) naast.querySelector('button').focus();
            else if (event.key === 'ArrowUp') zoek.focus();
            return;
        }
        if (event.key !== 'Escape') return;
        reset();
        zoek.focus();
    });
}
