/*
 * Passkeys (WebAuthn) of the fallback admin. See Auth\PasskeyController.
 *
 * Login page:
 *   <input autocomplete="username webauthn">           the browser offers a saved passkey in
 *                                                        the field's suggestions (conditional UI)
 *   <button data-passkey-login                           opens the browser's passkey dialog
 *           data-options-url data-url data-csrf>         (also for the QR code from a phone)
 *   <p data-passkey-error hidden>                        where errors go
 *
 * Profile:
 *   <button data-passkey-confirm data-options-url data-url data-csrf>   confirm with a passkey
 *   <form data-passkey-add data-options-url action>                       add one (field "name")
 *
 * The server answers with { redirect } on success, or a validation error (422) whose message
 * is shown.
 */
(() => {
    if (! window.PublicKeyCredential) {
        document.querySelectorAll('[data-passkey-login], [data-passkey-confirm], [data-passkey-add]').forEach((element) => {
            const error = errorFor(element);
            if (error) {
                error.textContent = 'Deze browser ondersteunt geen passkeys.';
                error.hidden = false;
            }
            element.querySelectorAll('button').forEach((button) => { button.disabled = true; });
            if (element.matches('button')) element.disabled = true;
        });

        return;
    }

    function errorFor(element) {
        return element.closest('[data-passkeys]')?.querySelector('[data-passkey-error]');
    }

    function showError(element, message) {
        const error = errorFor(element);
        if (! error) return;
        error.textContent = message;
        error.hidden = ! message;
    }

    // --- base64url <-> ArrayBuffer, for browsers without the JSON helpers ---

    const toBuffer = (value) => {
        const base64 = value.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(value.length / 4) * 4, '=');
        return Uint8Array.from(atob(base64), (c) => c.charCodeAt(0)).buffer;
    };

    const toBase64url = (buffer) => btoa(String.fromCharCode(...new Uint8Array(buffer)))
        .replace(/\+/g, '-').replace(/\//g, '_').replace(/=+$/, '');

    const withBuffers = (descriptors) => (descriptors || []).map((d) => ({ ...d, id: toBuffer(d.id) }));

    function requestOptions(json) {
        if (PublicKeyCredential.parseRequestOptionsFromJSON) {
            return PublicKeyCredential.parseRequestOptionsFromJSON(json);
        }
        return { ...json, challenge: toBuffer(json.challenge), allowCredentials: withBuffers(json.allowCredentials) };
    }

    function creationOptions(json) {
        if (PublicKeyCredential.parseCreationOptionsFromJSON) {
            return PublicKeyCredential.parseCreationOptionsFromJSON(json);
        }
        return {
            ...json,
            challenge: toBuffer(json.challenge),
            user: { ...json.user, id: toBuffer(json.user.id) },
            excludeCredentials: withBuffers(json.excludeCredentials),
        };
    }

    function credentialJson(credential) {
        if (typeof credential.toJSON === 'function') {
            try { return credential.toJSON(); } catch { /* some password managers: fall through */ }
        }
        const response = {};
        for (const key of ['clientDataJSON', 'authenticatorData', 'signature', 'userHandle', 'attestationObject']) {
            if (credential.response[key]) response[key] = toBase64url(credential.response[key]);
        }
        if (typeof credential.response.getTransports === 'function') {
            response.transports = credential.response.getTransports();
        }
        return {
            id: credential.id,
            rawId: toBase64url(credential.rawId),
            type: credential.type,
            response,
            clientExtensionResults: credential.getClientExtensionResults(),
            authenticatorAttachment: credential.authenticatorAttachment ?? undefined,
        };
    }

    // --- talking to the server ---

    async function getOptions(url) {
        const response = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        const data = await response.json().catch(() => ({}));
        if (! response.ok) throw new Error(data.message || 'Er ging iets mis. Probeer het opnieuw.');
        return data.options;
    }

    async function send(url, csrf, body) {
        const response = await fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { Accept: 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': csrf },
            body: JSON.stringify(body),
        });
        const data = await response.json().catch(() => ({}));
        if (! response.ok) {
            const first = data.errors && Object.values(data.errors)[0];
            throw new Error((first && first[0]) || data.message || 'Er ging iets mis. Probeer het opnieuw.');
        }
        window.location.assign(data.redirect || window.location.href);
    }

    // The user closing the browser dialog is no error worth showing.
    const cancelled = (error) => error && (error.name === 'NotAllowedError' || error.name === 'AbortError');

    // --- login ---

    const loginButton = document.querySelector('[data-passkey-login]');
    if (loginButton) {
        const { optionsUrl, url, csrf } = loginButton.dataset;
        const remember = () => document.querySelector('input[name=remember]')?.checked ?? false;
        let conditional = null;

        const login = async (mediation, signal) => {
            const options = await getOptions(optionsUrl);
            const credential = await navigator.credentials.get({
                publicKey: requestOptions(options),
                ...(mediation ? { mediation } : {}),
                ...(signal ? { signal } : {}),
            });
            await send(url, csrf, { credential: credentialJson(credential), remember: remember() });
        };

        // Offer a saved passkey in the e-mail field's suggestions, where the browser can.
        const startConditional = async () => {
            if (! (await PublicKeyCredential.isConditionalMediationAvailable?.())) return;
            conditional = new AbortController();
            login('conditional', conditional.signal).catch((error) => {
                if (! cancelled(error)) showError(loginButton, error.message);
            });
        };

        loginButton.addEventListener('click', async () => {
            // One WebAuthn request at a time: stop the one behind the suggestions first.
            conditional?.abort();
            conditional = null;
            showError(loginButton, '');
            loginButton.disabled = true;
            try {
                await login();
            } catch (error) {
                if (! cancelled(error)) showError(loginButton, error.message);
                startConditional();
            } finally {
                loginButton.disabled = false;
            }
        });

        startConditional();
    }

    // --- profile: confirm with a passkey ---

    const confirmButton = document.querySelector('[data-passkey-confirm]');
    if (confirmButton) {
        confirmButton.addEventListener('click', async () => {
            const { optionsUrl, url, csrf } = confirmButton.dataset;
            showError(confirmButton, '');
            confirmButton.disabled = true;
            try {
                const options = await getOptions(optionsUrl);
                const credential = await navigator.credentials.get({ publicKey: requestOptions(options) });
                await send(url, csrf, { credential: credentialJson(credential) });
            } catch (error) {
                if (! cancelled(error)) showError(confirmButton, error.message);
                confirmButton.disabled = false;
            }
        });
    }

    // --- profile: add a passkey ---

    const addForm = document.querySelector('[data-passkey-add]');
    if (addForm) {
        addForm.addEventListener('submit', async (event) => {
            event.preventDefault();
            const button = addForm.querySelector('button[type=submit]');
            const csrf = addForm.querySelector('input[name=_token]').value;
            showError(addForm, '');
            button.disabled = true;
            try {
                const options = await getOptions(addForm.dataset.optionsUrl);
                const credential = await navigator.credentials.create({ publicKey: creationOptions(options) });
                await send(addForm.action, csrf, { name: addForm.elements.name.value, credential: credentialJson(credential) });
            } catch (error) {
                if (error && error.name === 'InvalidStateError') {
                    showError(addForm, 'Deze passkey is al toegevoegd.');
                } else if (! cancelled(error)) {
                    showError(addForm, error.message);
                }
                button.disabled = false;
            }
        });
    }
})();
