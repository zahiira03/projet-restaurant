const comptage = document.querySelector('[data-comptage]');
if (comptage) {
    const lignes = [...comptage.querySelectorAll('[data-comptage-ligne]')].map(ligne => ({
        ligne,
        selection: ligne.querySelector('[data-comptage-article]'),
        quantite: ligne.querySelector('[data-comptage-quantite]'),
        observation: ligne.querySelector('[data-comptage-observation]'),
        ecart: ligne.querySelector('[data-comptage-ecart]'),
    }));
    const recherche = comptage.querySelector('[data-comptage-recherche]');
    const type = comptage.querySelector('[data-comptage-type]');
    const categorie = comptage.querySelector('[data-comptage-categorie]');
    const seulementSelection = comptage.querySelector('[data-comptage-selection]');
    const date = comptage.querySelector('[data-comptage-date]');
    const message = comptage.querySelector('[data-comptage-message]');
    const formatter = new Intl.NumberFormat('fr', {maximumFractionDigits: 3});
    const normaliser = texte => texte.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{Diacritic}/gu, '').trim();
    let requeteApercu;

    const filtrer = () => {
        const texte = normaliser(recherche.value);
        let visibles = 0;
        for (const {ligne, selection} of lignes) {
            ligne.hidden = !normaliser(ligne.dataset.nom).includes(texte)
                || (type.value && type.value !== ligne.dataset.type)
                || (categorie.value && categorie.value !== ligne.dataset.categorie)
                || (seulementSelection.checked && !selection.checked);
            if (!ligne.hidden) ++visibles;
        }
        comptage.querySelector('[data-comptage-vide]').hidden = visibles > 0;
    };

    const actualiser = () => {
        const totaux = {selection: 0, compte: 0, vide: 0, ecart: 0};
        for (const {ligne, selection, quantite, observation, ecart} of lignes) {
            quantite.disabled = observation.disabled = !selection.checked;
            ecart.className = 'status-badge suivi-neutre';
            const valeur = quantite.value.trim().replace(',', '.');
            if (!selection.checked) {
                ecart.textContent = '—';
                continue;
            }
            ++totaux.selection;
            if (!valeur || !/^\d{1,9}(?:\.\d{1,3})?$/.test(valeur)) {
                ++totaux.vide;
                ecart.textContent = valeur ? 'Quantité invalide' : 'Non compté';
                continue;
            }
            ++totaux.compte;
            const difference = Math.round(Number(valeur) * 1000) - Math.round(Number(ligne.dataset.theorique) * 1000);
            if (difference) ++totaux.ecart;
            ecart.textContent = (difference > 0 ? '+' : '') + formatter.format(difference / 1000);
            ecart.className = 'status-badge suivi-' + (difference > 0 ? 'normal' : difference < 0 ? 'rupture' : 'neutre');
        }
        for (const [nom, total] of Object.entries(totaux)) {
            comptage.querySelector('[data-compteur="' + nom + '"]').textContent = total;
        }
    };
    comptage.addEventListener('input', actualiser);
    comptage.addEventListener('change', filtrer);
    recherche.addEventListener('input', filtrer);
    date?.addEventListener('change', async () => {
        requeteApercu?.abort();
        const requete = new AbortController();
        requeteApercu = requete;
        const url = new URL(location.href);
        url.searchParams.set('apercu', date.value);
        try {
            const reponse = await fetch(url, {signal: requete.signal, cache: 'no-store'});
            if (!reponse.ok) throw new Error('Aperçu indisponible');
            const soldes = await reponse.json();
            for (const {ligne} of lignes) {
                ligne.dataset.theorique = soldes[ligne.dataset.article] ?? '0';
                ligne.querySelector('[data-comptage-theorique]').textContent = formatter.format(Number(ligne.dataset.theorique));
            }
            message.textContent = '';
            actualiser();
        } catch (erreur) {
            if (erreur.name !== 'AbortError') message.textContent = 'Aperçu indisponible pour cette date.';
        }
    });
    comptage.addEventListener('submit', event => {
        if (event.submitter?.value === 'valider' && !window.confirm('Valider définitivement cet inventaire et appliquer les écarts au stock ?')) {
            event.preventDefault();
        }
    });
    actualiser();
    filtrer();
}
