const passwordToggle = document.querySelector('[data-toggle-password]');
const passwordInput = document.getElementById('login-password');

if (passwordToggle && passwordInput) {

    passwordToggle.addEventListener('click', () => {

        const afficher = passwordInput.type === 'password';

        passwordInput.type = afficher ? 'text' : 'password';

        passwordToggle.setAttribute(
            'aria-label',
            afficher
                ? 'Masquer le mot de passe'
                : 'Afficher le mot de passe'
        );

        passwordToggle.setAttribute(
            'aria-pressed',
            String(afficher)
        );

    });

}