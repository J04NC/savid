/**
 * Envoltorio sobre fetch() para distinguir una sesión/CSRF expirada (403/401
 * con cuerpo no-JSON, p. ej. el HTML de login o el texto plano del
 * middleware CSRF — ver core/Router.php) de una caída de red real. Sin esto,
 * r.json() lanza una excepción de parseo en ambos casos y el .catch() que la
 * recibe no puede distinguirlas, así que todo se reportaba como "Error de
 * conexión" aunque el problema real fuera que había que volver a loguearse.
 * Patrón validado primero en app/views/usuario/permisos.php.
 */
(function () {
    "use strict";

    async function fetchJsonSafe(url, options) {
        let r;
        try {
            r = await fetch(url, options);
        } catch (e) {
            return {
                ok: false,
                networkError: true,
                expired: false,
                status: 0,
                data: null,
                message: "Error de conexión (sin red con el servidor)."
            };
        }

        const texto = await r.text();
        let data = null;
        try {
            data = JSON.parse(texto);
        } catch (e) {
            data = null;
        }

        if (data === null) {
            const expiro = r.status === 401 || r.status === 403;
            const extracto = texto.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim().slice(0, 160);
            const message = expiro
                ? "Su sesión expiró. Recargue la página (F5) e inicie sesión de nuevo."
                : ("El servidor respondió HTTP " + r.status + (extracto ? ("\n\n" + extracto) : " (respuesta vacía)"));

            return { ok: false, networkError: false, expired: expiro, status: r.status, data: null, message: message };
        }

        return {
            ok: !!data.success,
            networkError: false,
            expired: false,
            status: r.status,
            data: data,
            message: data.message || data.error || null
        };
    }

    window.fetchJsonSafe = fetchJsonSafe;
})();
