<style>
    .am-footer {
        margin-top: 60px;
        background: #ffffff;
        border-top: 1px solid var(--border, #e2e8f0);
        padding: 28px 0;
        font-size: 0.88rem;
        color: var(--muted, #64748b);
    }

    .am-footer-inner {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 16px;
    }

    .am-footer-brand {
        font-weight: 700;
        color: var(--brand, #10213b);
    }

    .am-footer-links {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 18px;
    }

    .am-footer-links a,
    .am-footer-links button {
        color: var(--muted, #64748b);
        text-decoration: none;
        background: none;
        border: none;
        padding: 0;
        margin: 0;
        width: auto;
        font-size: 0.86rem;
        font-family: inherit;
        cursor: pointer;
        transition: color 0.15s ease;
    }

    .am-footer-links a:hover,
    .am-footer-links button:hover {
        color: var(--brand, #10213b);
        text-decoration: underline;
    }

    /* Banner de Cookies */
    .cookie-banner {
        position: fixed;
        bottom: 20px;
        left: 20px;
        right: 20px;
        max-width: 780px;
        margin: 0 auto;
        background: #10213b;
        color: #f8fafc;
        padding: 18px 22px;
        border-radius: 14px;
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.28);
        z-index: 9998;
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 18px;
        flex-wrap: wrap;
    }

    .cookie-banner.visible {
        display: flex;
    }

    .cookie-banner-text {
        flex: 1;
        min-width: 240px;
        font-size: 0.86rem;
        line-height: 1.45;
    }

    .cookie-banner-text a {
        color: #93c5fd;
        text-decoration: underline;
    }

    .cookie-banner-actions {
        display: flex;
        gap: 8px;
        flex-wrap: wrap;
    }

    .btn-cookie {
        padding: 8px 14px;
        border-radius: 8px;
        font-size: 0.84rem;
        font-weight: 600;
        cursor: pointer;
        border: 1px solid transparent;
        width: auto;
        margin: 0;
    }

    .btn-cookie-accept {
        background: #22c55e;
        color: #052e16;
    }

    .btn-cookie-reject {
        background: transparent;
        color: #e2e8f0;
        border-color: #475569;
    }

    .btn-cookie-config {
        background: #1e293b;
        color: #f8fafc;
        border-color: #334155;
    }

    /* Modal de configuració de cookies */
    .cookie-modal-bg {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.55);
        z-index: 9999;
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
    }

    .cookie-modal-bg.visible {
        display: flex;
    }

    .cookie-modal {
        background: #ffffff;
        color: var(--text, #0f172a);
        max-width: 500px;
        width: 100%;
        border-radius: 14px;
        padding: 24px;
        box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
    }

    .cookie-item {
        border: 1px solid var(--border, #e2e8f0);
        border-radius: 10px;
        padding: 12px 14px;
        margin-bottom: 10px;
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 12px;
    }
</style>

<footer class="am-footer">
    <div class="container am-footer-inner">
        <div>
            <span class="am-footer-brand">Borsa de Treball: Aula Magna</span>
            <span> · © <?= date('Y') ?> Tots els drets reservats.</span>
        </div>
        <div class="am-footer-links">
            <a href="/legal/avis_legal.php">Avís Legal</a>
            <a href="/legal/privacitat.php">Política de Privacitat</a>
            <a href="/legal/cookies.php">Política de Cookies</a>
            <button type="button" onclick="obrirConfigCookies()">Configurar cookies</button>
        </div>
    </div>
</footer>

<!-- Banner flotant de cookies -->
<div id="cookie-banner" class="cookie-banner" role="dialog" aria-label="Avís de cookies">
    <div class="cookie-banner-text">
        Utilitzem <strong>cookies tècniques</strong> necessàries per al funcionament del web (sessió i seguretat) i, si ho acceptes, cookies de preferències o analítica. Pots consultar més informació a la <a href="/legal/cookies.php">Política de Cookies</a>.
    </div>
    <div class="cookie-banner-actions">
        <button type="button" class="btn-cookie btn-cookie-config" onclick="obrirConfigCookies()">Configurar</button>
        <button type="button" class="btn-cookie btn-cookie-reject" onclick="guardarPreferenciesCookies(false)">Només necessàries</button>
        <button type="button" class="btn-cookie btn-cookie-accept" onclick="guardarPreferenciesCookies(true)">Acceptar totes</button>
    </div>
</div>

<!-- Modal de preferències -->
<div id="cookie-modal-bg" class="cookie-modal-bg" role="dialog" aria-modal="true">
    <div class="cookie-modal">
        <h2 style="margin: 0 0 6px;">Configuració de cookies</h2>
        <p style="font-size: 0.86rem; color: var(--muted, #64748b); margin: 0 0 16px;">
            Pots activar o desactivar les cookies opcionals. Les tècniques són imprescindibles perquè funcioni l'inici de sessió i la seguretat.
        </p>

        <div class="cookie-item">
            <div>
                <strong style="font-size: 0.9rem;">Cookies tècniques (Necessàries)</strong>
                <div style="font-size: 0.8rem; color: var(--muted, #64748b);">Manteniment de sessió (`PHPSESSID`), seguretat i preferències de navegació.</div>
            </div>
            <input type="checkbox" checked disabled style="width: auto; margin: 0;">
        </div>

        <div class="cookie-item">
            <div>
                <strong style="font-size: 0.9rem;">Cookies d'analítica i millora</strong>
                <div style="font-size: 0.8rem; color: var(--muted, #64748b);">Ens ajuden a entendre l'ús de la borsa de treball de forma agregada.</div>
            </div>
            <input type="checkbox" id="cookie-analitica" style="width: auto; margin: 0;">
        </div>

        <div style="display: flex; justify-content: flex-end; gap: 8px; margin-top: 18px;">
            <button type="button" class="btn btn-outline" style="width: auto; margin: 0; padding: 7px 14px;" onclick="tancarConfigCookies()">Cancel·lar</button>
            <button type="button" class="btn" style="width: auto; margin: 0; padding: 7px 14px;" onclick="desarDesDelModal()">Desar preferències</button>
        </div>
    </div>
</div>

<script>
    (function() {
        const KEY = 'cookies_aulamagna';
        const banner = document.getElementById('cookie-banner');
        const modal = document.getElementById('cookie-modal-bg');
        const chkAnalitica = document.getElementById('cookie-analitica');

        function carregar() {
            try {
                const raw = localStorage.getItem(KEY);
                return raw ? JSON.parse(raw) : null;
            } catch (e) {
                return null;
            }
        }

        window.guardarPreferenciesCookies = function(analitica) {
            const dades = {
                tecniques: true,
                analitica: Boolean(analitica),
                data: new Date().toISOString()
            };
            localStorage.setItem(KEY, JSON.stringify(dades));
            banner.classList.remove('visible');
            modal.classList.remove('visible');
        };

        window.obrirConfigCookies = function() {
            const actual = carregar();
            chkAnalitica.checked = actual ? Boolean(actual.analitica) : false;
            modal.classList.add('visible');
        };

        window.tancarConfigCookies = function() {
            modal.classList.remove('visible');
        };

        window.desarDesDelModal = function() {
            window.guardarPreferenciesCookies(chkAnalitica.checked);
        };

        if (!carregar()) {
            banner.classList.add('visible');
        }
    })();
</script>