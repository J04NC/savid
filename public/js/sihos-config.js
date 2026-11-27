(function () {
    'use strict';

    const btn = document.getElementById('btnProbarSihos');
    const status = document.getElementById('sihosConexionStatus');
    if (!btn || !status) return;

    btn.addEventListener('click', function () {
        const empresaId = btn.getAttribute('data-empresa-id') || '';

        btn.disabled = true;
        status.textContent = 'Probando…';

        fetchJsonSafe('?url=sihos/configProbar&empresa_id=' + encodeURIComponent(empresaId), {
            method: 'POST',
            credentials: 'same-origin',
        })
            .then(function (res) {
                const j = res.data;
                status.textContent = j ? (j.message || (j.ok ? 'Listo' : 'Error')) : res.message;
                btn.disabled = false;
            });
    });
})();
