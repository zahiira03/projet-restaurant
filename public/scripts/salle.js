const normaliserSalle = (texte) => texte.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{Diacritic}/gu, '').trim();
let filtreSalle = 'tous';
let rechercheSalle = '';
let disponiblesSalle = false;
let mutationSalle = false;

function actualiserCatalogue() {
    const catalogue = document.querySelector('[data-catalogue-salle]');
    if (!catalogue) return;
    const texte = normaliserSalle(rechercheSalle);
    let visibles = 0;
    for (const carte of catalogue.querySelectorAll('[data-cle]')) {
        const dansCategorie = filtreSalle === 'tous' || filtreSalle === carte.dataset.type
            || filtreSalle === 'categorie-' + carte.dataset.categorie;
        carte.hidden = (disponiblesSalle && carte.hasAttribute('data-indisponible')) || !dansCategorie || !normaliserSalle(carte.dataset.recherche).includes(texte);
        if (!carte.hidden) visibles++;
    }
    for (const bouton of catalogue.querySelectorAll('[data-salle-filtre]')) {
        const actif = bouton.dataset.salleFiltre === filtreSalle;
        bouton.setAttribute('aria-pressed', String(actif));
        bouton.classList.toggle('secondary', !actif);
    }
    catalogue.querySelector('[data-catalogue-vide]').hidden = visibles > 0;
    catalogue.querySelector('[data-catalogue-recherche]').value = rechercheSalle;
    catalogue.querySelector('[data-catalogue-disponibles]').checked = disponiblesSalle;
}

document.addEventListener('click', (event) => {
    const filtre = event.target.closest('[data-salle-filtre]');
    if (filtre) {
        filtreSalle = filtre.dataset.salleFiltre;
        actualiserCatalogue();
    }
    const ajout = event.target.closest('[data-salle-ajouter]');
    if (!ajout || mutationSalle) return;
    const form = document.getElementById('salle-ajouter');
    const choix = [...form.querySelectorAll('input[type="radio"]')].find((radio) => radio.value === ajout.dataset.salleAjouter);
    if (choix) {
        choix.checked = true;
        form.requestSubmit();
    }
});
document.addEventListener('change', (event) => {
    if (event.target.matches('[data-catalogue-disponibles]')) {
        disponiblesSalle = event.target.checked;
        actualiserCatalogue();
    }
});
document.addEventListener('input', (event) => {
    if (event.target.matches('[data-catalogue-recherche]')) {
        rechercheSalle = event.target.value;
        actualiserCatalogue();
    }
});

document.addEventListener('submit', async (event) => {
    const formulaire = event.target;
    if (!formulaire.matches('[data-salle-partiel]')) return;
    event.preventDefault();
    if (mutationSalle) return;
    mutationSalle = true;
    const espace = document.querySelector('[data-salle-espace]');
    const selection = document.querySelector('#salle-ajouter input:checked')?.value;
    const focusAjout = document.activeElement?.matches('[data-salle-ajouter]');
    const message = espace.querySelector('[data-salle-message]');
    espace.setAttribute('aria-busy', 'true');
    try {
        const reponse = await fetch(formulaire.action, {method: 'POST', body: new FormData(formulaire)});
        if (!reponse.ok) throw new Error('Réponse de mise à jour invalide');
        const page = new DOMParser().parseFromString(await reponse.text(), 'text/html');
        const nouveau = page.querySelector('[data-salle-espace]');
        if (!nouveau) {
            window.location.assign(reponse.url);
            return;
        }
        espace.replaceWith(nouveau);
        actualiserCatalogue();
        nouveau.querySelector('[data-salle-message]').textContent = reponse.redirected ? 'Commande mise à jour.' : '';
        const bouton = focusAjout && [...nouveau.querySelectorAll('[data-salle-ajouter]')].find((element) =>
            element.dataset.salleAjouter === selection && !element.disabled && !element.closest('[hidden]'));
        (bouton || nouveau.querySelector('#titre-recapitulatif')).focus({preventScroll: true});
    } catch {
        message.textContent = 'Impossible de confirmer la mise à jour. Rechargez la commande avant de réessayer.';
    } finally {
        espace.removeAttribute('aria-busy');
        mutationSalle = false;
    }
});

for (const liste of document.querySelectorAll('[data-salle-liste]')) {
    const lignes = [...liste.querySelectorAll('[data-salle-commande]')];
    const recherche = liste.querySelector('[data-salle-recherche]');
    const date = liste.querySelector('[data-salle-date]');
    const pages = liste.querySelector('[data-salle-pages]');
    const taille = 12;
    let page = 1;
    const afficher = () => {
        const texte = recherche.value.trim();
        const resultats = lignes.filter((ligne) =>
            (!date?.value || date.value === ligne.dataset.date)
            && (ligne.dataset.numero.includes(texte) || ligne.dataset.table.includes(texte)));
        const debut = (page - 1) * taille;
        const visibles = new Set(resultats.slice(debut, debut + taille));
        lignes.forEach((ligne) => { ligne.hidden = !visibles.has(ligne); });
        liste.querySelector('[data-salle-liste-vide]').hidden = resultats.length > 0;
        liste.querySelector('[data-salle-resultats]').textContent = resultats.length + ' commande(s)';
        pages.replaceChildren();
        for (let numero = Math.max(1, page - 2); numero <= Math.min(Math.ceil(resultats.length / taille), page + 2); numero++) {
            const bouton = document.createElement('button');
            bouton.className = numero === page ? 'button' : 'button secondary';
            bouton.textContent = numero;
            if (numero === page) bouton.setAttribute('aria-current', 'page');
            bouton.addEventListener('click', () => {
                page = numero;
                afficher();
                pages.querySelector('[aria-current]').focus();
            });
            pages.append(bouton);
        }
    };
    const filtrer = () => { page = 1; afficher(); };
    recherche.addEventListener('input', filtrer);
    date?.addEventListener('change', filtrer);
    afficher();
}

document.documentElement.classList.add('salle-js');
actualiserCatalogue();
