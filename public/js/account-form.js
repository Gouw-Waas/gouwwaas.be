/*
 * Organisatie → Gebruikers & teams, the account form: the group number, function codes and
 * admin checkbox only apply to "Inloggen met: Groepsadmin", so they are hidden for
 * "Wachtwoord". Without JavaScript they stay visible (the server ignores them for a password
 * account).
 */
(() => {
    const choice = document.querySelector('[data-login-choice]');
    const teamFields = document.querySelector('[data-team-fields]');

    if (! choice || ! teamFields) {
        return;
    }

    const update = () => {
        const selected = choice.querySelector('input[name="login"]:checked');
        teamFields.hidden = selected?.value !== 'groepsadmin';
    };

    choice.addEventListener('change', update);
    update();
})();
