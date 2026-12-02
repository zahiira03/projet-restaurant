const choixComplets = new WeakMap();

function filtrerChoix(select, correspond, conserverSelection) {
    if (!choixComplets.has(select)) {
        choixComplets.set(select, [...select.children].map((choix) => choix.cloneNode(true)));
    }

    const selection = select.value;
    const retenir = (option) => !option.value || correspond(option) || (conserverSelection && selection === option.value);
    const choixFiltres = choixComplets.get(select).flatMap((choix) => {
        if (choix.tagName !== 'OPTGROUP') {
            return retenir(choix) ? [choix.cloneNode(true)] : [];
        }

        const groupe = choix.cloneNode(false);
        groupe.append(...[...choix.children].filter(retenir).map((option) => option.cloneNode(true)));
        return groupe.children.length ? [groupe] : [];
    });

    select.replaceChildren(...choixFiltres);
    select.value = [...select.options].some((option) => option.value === selection) ? selection : '';
}

function normaliser(texte) {
    return texte.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{Diacritic}/gu, '');
}

for (const zone of document.querySelectorAll('[data-filtrage-categories]')) {
    const categorie = zone.querySelector('[data-categorie-composant]');
    if (categorie) {
        const recherche = zone.querySelector('[data-recherche-composant]');
        const prototype = zone.querySelector('template');
        const categories = new Map();
        for (const option of prototype.content.querySelectorAll('option[data-libelle-categorie]')) {
            if (option.dataset.libelleCategorie) {
                categories.set(option.dataset.categorie, option.dataset.libelleCategorie);
            }
        }
        for (const [id, nom] of [...categories].sort((a, b) => a[1].localeCompare(b[1], 'fr'))) {
            categorie.add(new Option(nom, id));
        }

        const actualiser = () => {
            const texte = normaliser(recherche.value.trim());
            for (const select of zone.querySelectorAll('select[data-composant]')) {
                filtrerChoix(select, (option) =>
                    (!categorie.value || option.dataset.categorie === categorie.value)
                    && normaliser(option.dataset.nom || '').includes(texte), true);
            }
        };
        categorie.addEventListener('change', actualiser);
        recherche.addEventListener('input', actualiser);
        new MutationObserver(actualiser).observe(zone.querySelector('[data-lignes]'), {childList: true});
        continue;
    }

    const boutons = zone.querySelectorAll('[data-filtre-categorie]');
    const select = zone.querySelector('select[data-composant]');
    const cartes = zone.querySelectorAll('.catalogue-carte');
    for (const bouton of boutons) {
        bouton.addEventListener('click', () => {
            for (const filtre of boutons) {
                filtre.setAttribute('aria-pressed', String(filtre === bouton));
                filtre.classList.toggle('secondary', filtre !== bouton);
            }
            const correspond = (option) =>
                !bouton.dataset.filtreCategorie || option.dataset.categorie === bouton.dataset.filtreCategorie;
            if (select) {
                filtrerChoix(select, correspond, false);
            }
            for (const carte of cartes) {
                const choix = carte.querySelector('input[type="radio"]');
                carte.hidden = !correspond(choix);
                choix.disabled = carte.hidden;
                if (carte.hidden) {
                    choix.checked = false;
                }
            }
            for (const groupe of zone.querySelectorAll('fieldset')) {
                groupe.hidden = !groupe.querySelector('.catalogue-carte:not([hidden])');
            }
        });
    }
}
