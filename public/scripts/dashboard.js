const periodeDashboard = document.querySelector('[data-dashboard-periode]');
const datesDashboard = document.querySelector('[data-dashboard-dates]');
const afficherDates = () => { datesDashboard.hidden = periodeDashboard.value !== 'personnalisee'; };
periodeDashboard.addEventListener('change', afficherDates);
afficherDates();

const francs = new Intl.NumberFormat('fr', {minimumFractionDigits: 2, maximumFractionDigits: 2});
const datesCourtes = new Intl.DateTimeFormat('fr', {day: 'numeric', month: 'short', timeZone: 'UTC'});
const jourMs = 86400000;

function svg(parent, balise, attributs, texte = '') {
    const noeud = document.createElementNS('http://www.w3.org/2000/svg', balise);
    for (const [nom, valeur] of Object.entries(attributs)) noeud.setAttribute(nom, valeur);
    if (texte) noeud.textContent = texte;
    parent.append(noeud);
    return noeud;
}

function tracerCourbe(graphique) {
    const donnees = JSON.parse(graphique.dataset.courbe);
    const debut = Date.parse(graphique.dataset.debut);
    const fin = Date.parse(graphique.dataset.fin);
    const parJour = new Map(donnees.map(point => [Date.parse(point.jour), point]));
    // Pour les périodes longues, conserver les jours de vente et les bords des intervalles à zéro.
    const positions = new Set([debut, fin]);
    for (const jour of parJour.keys()) {
        for (const date of [jour - jourMs, jour, jour + jourMs]) {
            if (date >= debut && date <= fin) positions.add(date);
        }
    }
    const points = [...positions].sort((a, b) => a - b)
        .map(jour => ({jour, ...(parJour.get(jour) || {ca: 0, marge: 0})}));
    let bas = 0;
    let haut = 0;
    for (const point of points) {
        bas = Math.min(bas, Number(point.marge));
        haut = Math.max(haut, Number(point.ca), Number(point.marge));
    }
    if (bas === haut) haut = 1;
    const x = jour => debut === fin ? 355 : 90 + 525 * (jour - debut) / (fin - debut);
    const y = montant => 18 + 168 * (haut - montant) / (haut - bas);
    const graduations = new Set([bas, haut, 0, (haut + bas) / 2]);
    for (const montant of graduations) {
        const ordonnee = y(montant);
        svg(graphique, 'line', {x1: 89, y1: ordonnee, x2: 615, y2: ordonnee, class: 'dashboard-grille-svg'});
        svg(graphique, 'text', {x: 83, y: ordonnee + 4, 'text-anchor': 'end'}, francs.format(montant) + ' DH');
    }
    const nombreJours = Math.round((fin - debut) / jourMs);
    const graduationsDate = new Set([0, Math.round(nombreJours / 2), nombreJours]);
    for (const decalage of graduationsDate) {
        const jour = debut + decalage * jourMs;
        svg(graphique, 'text', {x: x(jour), y: 213, 'text-anchor': decalage === 0 && nombreJours ? 'start' : (decalage === nombreJours && nombreJours ? 'end' : 'middle')}, datesCourtes.format(jour));
    }
    for (const [cle, classe] of [['ca', 'dashboard-trait-ca'], ['marge', 'dashboard-trait-marge']]) {
        let chemin = '';
        let precedent = false;
        for (const point of points) {
            if (point[cle] === null) {
                precedent = false;
                continue;
            }
            chemin += (precedent ? ' L ' : ' M ') + x(point.jour) + ' ' + y(Number(point[cle]));
            precedent = true;
        }
        svg(graphique, 'path', {d: chemin, class: classe, fill: 'none'});
        for (const point of points.filter(point => point[cle] !== null && parJour.has(point.jour))) {
            const cercle = svg(graphique, 'circle', {cx: x(point.jour), cy: y(Number(point[cle])), r: 3.5, class: classe});
            svg(cercle, 'title', {}, datesCourtes.format(point.jour) + ' · ' + francs.format(Number(point[cle])) + ' DH');
        }
    }
}

for (const graphique of document.querySelectorAll('[data-courbe]')) tracerCourbe(graphique);
for (const anneau of document.querySelectorAll('[data-repartition]')) {
    const categories = JSON.parse(anneau.dataset.repartition);
    const total = categories.reduce((somme, categorie) => somme + Number(categorie.ca), 0);
    svg(anneau, 'circle', {cx: 60, cy: 60, r: 49, class: 'dashboard-anneau-fond'});
    let cumul = 0;
    categories.forEach((categorie, index) => {
        const part = 100 * Number(categorie.ca) / total;
        if (part <= 0) return;
        const segment = svg(anneau, 'circle', {
            cx: 60, cy: 60, r: 49, pathLength: 100, transform: 'rotate(-90 60 60)',
            'stroke-dasharray': part + ' ' + (100 - part), 'stroke-dashoffset': -cumul, 'data-couleur': index % 6,
        });
        svg(segment, 'title', {}, categorie.nom + ' · ' + francs.format(Number(categorie.ca)) + ' DH');
        cumul += part;
    });
}

const rentabilite = document.querySelector('[data-rentabilite]');
const rechercheRent = rentabilite.querySelector('[data-rent-recherche]');
const categorieRent = rentabilite.querySelector('[data-rent-categorie]');
const lignesRent = [...rentabilite.querySelectorAll('[data-rent-ligne]')];
const videRent = rentabilite.querySelector('[data-rent-vide]');
const pagesRent = rentabilite.querySelector('[data-rent-pages]');
const triRent = [...rentabilite.querySelectorAll('[data-rent-tri]')];
const normaliserRent = valeur => valeur.toLocaleLowerCase('fr').normalize('NFD').replace(/\p{Diacritic}/gu, '').trim();
let pageRent = 1;
let colonneRent = 'portions';
let sensRent = -1;

function afficherRentabilite() {
    const critere = normaliserRent(rechercheRent.value);
    const resultats = lignesRent.filter(ligne =>
        normaliserRent(ligne.dataset.nom).includes(critere)
        && (!categorieRent.value || ligne.dataset.categorie === categorieRent.value));
    resultats.sort((a, b) => {
        const gauche = a.dataset[colonneRent];
        const droite = b.dataset[colonneRent];
        if (gauche === '' || droite === '') return Number(gauche === '') - Number(droite === '');
        return sensRent * (['nom', 'categorie'].includes(colonneRent)
            ? gauche.localeCompare(droite, 'fr')
            : Number(gauche) - Number(droite));
    });
    const debut = (pageRent - 1) * 10;
    const visibles = resultats.slice(debut, debut + 10);
    for (const ligne of lignesRent) ligne.hidden = true;
    for (const ligne of visibles) {
        ligne.hidden = false;
        videRent.before(ligne);
    }
    videRent.hidden = resultats.length > 0;
    rentabilite.querySelector('[data-rent-resultats]').textContent = resultats.length
        ? 'Affichage de ' + (debut + 1) + ' à ' + (debut + visibles.length) + ' sur ' + resultats.length + ' plats'
        : '0 résultat';
    const nombrePages = Math.ceil(resultats.length / 10);
    pagesRent.replaceChildren();
    for (let numero = 1; numero <= nombrePages; numero++) {
        const bouton = document.createElement('button');
        bouton.type = 'button';
        bouton.className = numero === pageRent ? 'button' : 'button secondary';
        bouton.textContent = numero;
        bouton.setAttribute('aria-label', 'Page ' + numero);
        if (numero === pageRent) bouton.setAttribute('aria-current', 'page');
        bouton.addEventListener('click', () => {
            pageRent = numero;
            afficherRentabilite();
            pagesRent.querySelector('[aria-current]').focus();
        });
        pagesRent.append(bouton);
    }
}
function filtrerRentabilite() {
    pageRent = 1;
    afficherRentabilite();
}
rechercheRent.addEventListener('input', filtrerRentabilite);
categorieRent.addEventListener('change', filtrerRentabilite);
for (const bouton of triRent) {
    bouton.addEventListener('click', () => {
        const colonne = bouton.dataset.rentTri;
        sensRent = colonne === colonneRent ? -sensRent : (['nom', 'categorie'].includes(colonne) ? 1 : -1);
        colonneRent = colonne;
        for (const autre of triRent) {
            autre.closest('th').removeAttribute('aria-sort');
            autre.querySelector('span').textContent = autre !== bouton ? '↕' : (sensRent === 1 ? '↑' : '↓');
        }
        bouton.closest('th').setAttribute('aria-sort', sensRent === 1 ? 'ascending' : 'descending');
        filtrerRentabilite();
    });
}
afficherRentabilite();
