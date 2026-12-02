const unitesComposants = {G: 'g', ML: 'ml', PIECE: 'pièce'};

function afficherUnite(ligne) {
    const unite = ligne.querySelector('[data-unite-composant]');
    if (unite) {
        const option = ligne.querySelector('select[data-composant]').selectedOptions[0];
        unite.value = unitesComposants[option?.dataset.unite] ?? '—';
    }
}

for (const collection of document.querySelectorAll('[data-collection]')) {
    const lignes = collection.querySelector('[data-lignes]');
    const prototype = collection.querySelector('template');
    const ajouter = collection.querySelector('[data-ajouter]');
    let index = 0;
    lignes.querySelectorAll('[data-ligne]').forEach(afficherUnite);

    ajouter.addEventListener('click', () => {
        while (lignes.querySelector('[data-index="' + index + '"]')) index++;
        lignes.insertAdjacentHTML('beforeend', prototype.innerHTML.replaceAll('__name__', String(index++)));
        afficherUnite(lignes.lastElementChild);
        lignes.lastElementChild.querySelector('input, select')?.focus();
    });
    lignes.addEventListener('change', (event) => {
        if (event.target.matches('select[data-composant]')) afficherUnite(event.target.closest('[data-ligne]'));
    });
    lignes.addEventListener('click', (event) => {
        if (event.target.closest('[data-retirer]')) {
            event.target.closest('[data-ligne]').remove();
            ajouter.focus();
        }
    });
}
