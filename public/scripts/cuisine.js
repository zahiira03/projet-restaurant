const horloge = document.querySelector('[data-kds-horloge]');
const formatHeure = new Intl.DateTimeFormat('fr', {hour: '2-digit', minute: '2-digit'});
function actualiserHeures() {
    const maintenant = new Date();
    if (horloge) {
        horloge.dateTime = maintenant.toISOString();
        horloge.textContent = formatHeure.format(maintenant);
    }
    for (const temps of document.querySelectorAll('[data-kds-age]')) {
        const minutes = Math.max(0, Math.floor((maintenant - new Date(temps.dateTime)) / 60000));
        const heures = Math.floor(minutes / 60);
        temps.textContent = heures ? heures + ' h ' + String(minutes % 60).padStart(2, '0') : minutes + ' min';
    }
}
actualiserHeures();
setInterval(actualiserHeures, 15000);

const tableauCuisine = document.querySelector('[data-kds-board]');
if (tableauCuisine) {
    const recherche = tableauCuisine.querySelector('[data-kds-recherche]');
    const synchro = tableauCuisine.querySelector('[data-kds-sync]');
    const recharger = tableauCuisine.querySelector('[data-kds-actualiser]');
    const pleinEcran = tableauCuisine.querySelector('[data-kds-plein-ecran]');
    let actif = false;
    let pointeur = false;

    const filtrer = () => {
        const texte = recherche.value.trim().replace(/^#/, '');
        for (const colonne of tableauCuisine.querySelectorAll('[data-kds-colonne]')) {
            let affiches = 0;
            for (const ticket of colonne.querySelectorAll('[data-kds-ticket]')) {
                const tables = [ticket.dataset.table, ticket.dataset.table.padStart(2, '0')];
                ticket.hidden = ![...tables, ticket.dataset.commande].some((valeur) => valeur.includes(texte));
                if (!ticket.hidden) affiches++;
            }
            colonne.querySelector('[data-kds-vide]').hidden = affiches !== 0;
        }
    };

    const empreinte = (contenu) => {
        const copie = contenu.cloneNode(true);
        for (const element of copie.querySelectorAll('[data-kds-age], input[name="_token"]')) element.remove();
        for (const element of copie.querySelectorAll('[hidden]')) element.removeAttribute('hidden');
        return copie.innerHTML;
    };

    const actualiser = async (manuel = false) => {
        const actuel = tableauCuisine.querySelector('[data-kds-contenu]');
        const interactionEnCours = () => pointeur || actuel.contains(document.activeElement);
        if (actif || (!manuel && (document.hidden || interactionEnCours()))) return;
        actif = true;
        try {
            const reponse = await fetch(tableauCuisine.dataset.kdsUrl, {cache: 'no-store', signal: AbortSignal.timeout(4500)});
            const nouveau = reponse.ok && new DOMParser().parseFromString(await reponse.text(), 'text/html').querySelector('[data-kds-contenu]');
            if (!nouveau) throw new Error('Fragment indisponible');
            if (interactionEnCours() || document.hidden) return;
            if (empreinte(nouveau) !== empreinte(actuel)) {
                actuel.replaceWith(nouveau);
                filtrer();
                actualiserHeures();
            }
            synchro.textContent = 'Synchronisé';
            synchro.title = 'Dernière vérification à ' + formatHeure.format(new Date());
            synchro.removeAttribute('data-deconnecte');
        } catch {
            synchro.textContent = 'Synchronisation interrompue';
            synchro.setAttribute('data-deconnecte', '');
        } finally {
            actif = false;
        }
    };

    recherche.addEventListener('input', filtrer);
    recharger.addEventListener('click', () => actualiser(true));
    tableauCuisine.addEventListener('pointerdown', (event) => {
        pointeur = Boolean(event.target.closest('[data-kds-contenu]'));
    });
    document.addEventListener('pointerup', () => { pointeur = false; });
    document.addEventListener('pointercancel', () => { pointeur = false; });
    tableauCuisine.addEventListener('submit', () => { pointeur = true; });
    setInterval(actualiser, 5000);

    if (!document.fullscreenEnabled) pleinEcran.hidden = true;
    pleinEcran.addEventListener('click', async () => {
        try {
            if (document.fullscreenElement) await document.exitFullscreen();
            else await document.documentElement.requestFullscreen();
        } catch {
            pleinEcran.title = 'Le navigateur a refusé le plein écran.';
        }
    });
    document.addEventListener('fullscreenchange', () => {
        pleinEcran.querySelector('span').textContent = document.fullscreenElement ? 'Quitter le plein écran' : 'Plein écran';
    });
}
