const normaliserListe = (texte) => texte.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{Diacritic}/gu, '').trim();

for (const liste of document.querySelectorAll('[data-liste-gestion]')) {
    const lignes = [...liste.querySelectorAll('[data-ligne-liste]')];
    const donnees = lignes.map((ligne) => [...ligne.querySelectorAll('[data-valeur]')].map((cellule) => cellule.dataset.valeur));
    const recherche = liste.querySelector('[data-recherche-liste]');
    const filtres = [...liste.querySelectorAll('[data-filtre-colonne]')];
    const dateDebut = liste.querySelector('[data-filtre-date-debut]');
    const dateFin = liste.querySelector('[data-filtre-date-fin]');
    const pagination = liste.querySelector('[data-pagination]');
    const taille = 12;
    let page = 1;

    const afficher = () => {
        const texte = normaliserListe(recherche.value);
        const resultats = lignes.filter((ligne, index) => {
            const cellules = donnees[index];
            const date = ligne.dataset.dateListe;
            return (!dateDebut?.value || date >= dateDebut.value) && (!dateFin?.value || date <= dateFin.value)
                && normaliserListe(cellules.join(' ')).includes(texte)
                && filtres.every((filtre) => !filtre.value || cellules[filtre.dataset.filtreColonne] === filtre.value);
        });
        const debut = (page - 1) * taille;
        const fin = Math.min(debut + taille, resultats.length);
        const visibles = new Set(resultats.slice(debut, fin));
        for (const ligne of lignes) {
            ligne.hidden = !visibles.has(ligne);
            ligne.querySelector(':popover-open')?.hidePopover();
        }
        liste.querySelector('[data-liste-vide]').hidden = resultats.length > 0;
        liste.querySelector('[data-resultats]').textContent =
            `Affichage de ${resultats.length ? debut + 1 : 0} à ${fin} sur ${resultats.length} résultats`;
        pagination.replaceChildren();
        const pages = Math.ceil(resultats.length / taille);
        const boutonPage = (texte, cible, libelle) => {
            const bouton = document.createElement('button');
            bouton.type = 'button';
            bouton.className = cible === page ? 'button' : 'button secondary';
            bouton.textContent = texte;
            bouton.setAttribute('aria-label', libelle);
            if (cible === page) bouton.setAttribute('aria-current', 'page');
            bouton.addEventListener('click', () => {
                page = cible;
                afficher();
                pagination.querySelector('[aria-current]')?.focus();
            });
            pagination.append(bouton);
        };
        if (page > 1) boutonPage('‹', page - 1, 'Page précédente');
        for (let numero = Math.max(1, page - 2); numero <= Math.min(pages, page + 2); numero++) {
            boutonPage(String(numero), numero, 'Page ' + numero);
        }
        if (page < pages) boutonPage('›', page + 1, 'Page suivante');
    };

    const filtrer = () => {
        page = 1;
        afficher();
    };
    recherche.addEventListener('input', filtrer);
    dateDebut?.addEventListener('change', filtrer);
    dateFin?.addEventListener('change', filtrer);
    filtres.forEach((filtre) => filtre.addEventListener('change', filtrer));
    afficher();
}

for (const bouton of document.querySelectorAll('[popovertarget]')) {
    const menu = document.getElementById(bouton.getAttribute('popovertarget'));
    bouton.addEventListener('click', (event) => {
        event.preventDefault();
        if (menu.matches(':popover-open')) {
            menu.hidePopover();
            return;
        }
        menu.showPopover();
        const position = bouton.getBoundingClientRect();
        const hauteur = menu.offsetHeight;
        menu.style.left = Math.max(8, position.right - menu.offsetWidth) + 'px';
        menu.style.top = (position.bottom + hauteur + 12 <= window.innerHeight
            ? position.bottom + 4 : Math.max(8, position.top - hauteur - 4)) + 'px';
        menu.querySelector('a')?.focus();
    });
}

const dialogue = document.querySelector('[data-dialogue-gestion]');
if (dialogue) {
    const cadre = dialogue.querySelector('iframe');
    const titre = dialogue.querySelector('h2');
    let declencheur;
    const fermer = () => dialogue.close();
    dialogue.querySelector('[data-fermer-gestion]').addEventListener('click', fermer);
    dialogue.addEventListener('close', () => {
        cadre.removeAttribute('src');
        declencheur?.focus();
    });
    cadre.addEventListener('load', () => {
        if (!dialogue.open) return;
        const page = cadre.contentDocument;
        if (!page || page.URL === 'about:blank') return;
        if (new URL(page.URL).pathname === location.pathname) {
            location.reload();
            return;
        }
        const formulaire = page.querySelector('main form');
        if (!formulaire) {
            location.assign(page.URL);
            return;
        }
        page.body.classList.add('gestion-dans-modale');
        titre.textContent = page.querySelector('main h1')?.textContent ?? 'Formulaire';
        cadre.style.height = Math.min(page.querySelector('main').scrollHeight + 4, window.innerHeight * .72) + 'px';
        page.addEventListener('keydown', (event) => {
            if (event.key === 'Escape') fermer();
        });
        for (const retour of formulaire.querySelectorAll('a')) {
            if (new URL(retour.href).pathname === location.pathname) {
                retour.addEventListener('click', (event) => {
                    event.preventDefault();
                    fermer();
                });
            }
        }
        formulaire.querySelector('input:not([type=hidden]),select')?.focus();
    });
    document.addEventListener('click', (event) => {
        const lien = event.target.closest('[data-formulaire-modal]');
        if (!lien || event.button !== 0 || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
        event.preventDefault();
        const actions = lien.closest(':popover-open');
        declencheur = actions ? document.querySelector(`[popovertarget="${actions.id}"]`) : lien;
        actions?.hidePopover();
        titre.textContent = lien.textContent.trim();
        cadre.src = lien.href;
        dialogue.showModal();
    });
}
