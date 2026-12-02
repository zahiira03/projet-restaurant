const dialogue = document.getElementById('ajouter-compte');
const ajouter = document.querySelector('[data-ouvrir-compte]');

ajouter.addEventListener('click', () => dialogue.showModal());
dialogue.querySelectorAll('[data-fermer-compte]').forEach((bouton) => {
    bouton.addEventListener('click', () => dialogue.close());
});
dialogue.addEventListener('close', () => ajouter.focus());
if (dialogue.hasAttribute('data-rouvrir')) {
    dialogue.showModal();
}

let boutonActif;
let menuActif;

function fermerActions() {
    if (menuActif) {
        menuActif.hidePopover();
        boutonActif.setAttribute('aria-expanded', 'false');
        menuActif = undefined;
        boutonActif = undefined;
    }
}

document.querySelectorAll('[data-actions]').forEach((bouton) => {
    bouton.addEventListener('click', () => {
        const dejaOuvert = bouton === boutonActif;
        fermerActions();
        if (dejaOuvert) {
            return;
        }

        boutonActif = bouton;
        menuActif = document.getElementById(bouton.getAttribute('aria-controls'));
        menuActif.showPopover();
        bouton.setAttribute('aria-expanded', 'true');
        const position = bouton.getBoundingClientRect();
        const hauteur = menuActif.offsetHeight;
        menuActif.style.left = Math.max(8, position.right - menuActif.offsetWidth) + 'px';
        menuActif.style.top = (position.bottom + hauteur + 12 <= window.innerHeight
            ? position.bottom + 4 : Math.max(8, position.top - hauteur - 4)) + 'px';
        menuActif.querySelector('button').focus();
    });
});

document.addEventListener('click', (event) => {
    if (menuActif && !menuActif.contains(event.target) && !boutonActif.contains(event.target)) {
        fermerActions();
    }
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape' && menuActif) {
        boutonActif.focus();
        fermerActions();
    }
});
window.addEventListener('scroll', fermerActions, true);
window.addEventListener('resize', fermerActions);

document.querySelectorAll('[data-confirmer]').forEach((bouton) => {
    bouton.addEventListener('click', (event) => {
        if (!window.confirm(bouton.dataset.confirmer)) {
            event.preventDefault();
        }
    });
});
