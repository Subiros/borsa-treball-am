<style>
    .am-footer {
        margin-top: 72px;
        background: linear-gradient(180deg, #0f1f38 0%, #0b1628 100%);
        color: #cbd5e1;
        padding: 48px 0 24px;
        font-size: 0.9rem;
        border-top: 3px solid #2563eb;
    }

    .am-footer-grid {
        display: grid;
        grid-template-columns: 1.6fr 1fr 1fr;
        gap: 36px;
        padding-bottom: 32px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.08);
    }

    @media (max-width: 768px) {
        .am-footer-grid {
            grid-template-columns: 1fr;
            gap: 28px;
        }
    }

    .am-footer-brand {
        font-size: 1.15rem;
        font-weight: 800;
        color: #ffffff;
        letter-spacing: -0.01em;
        margin-bottom: 10px;
        display: inline-flex;
        align-items: center;
        gap: 8px;
    }

    .am-footer-desc {
        font-size: 0.88rem;
        line-height: 1.6;
        color: #94a3b8;
        max-width: 360px;
        margin: 0 0 14px;
    }

    .am-footer-contact {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #e2e8f0;
        text-decoration: none;
        font-size: 0.86rem;
        padding: 6px 12px;
        background: rgba(255, 255, 255, 0.06);
        border: 1px solid rgba(255, 255, 255, 0.1);
        border-radius: 8px;
        transition: background 0.2s ease, border-color 0.2s ease;
    }

    .am-footer-contact:hover {
        background: rgba(255, 255, 255, 0.12);
        border-color: rgba(255, 255, 255, 0.2);
    }

    .am-footer-title {
        font-size: 0.8rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #ffffff;
        margin: 0 0 14px;
    }

    .am-footer-list {
        list-style: none;
        padding: 0;
        margin: 0;
        display: flex;
        flex-direction: column;
        gap: 10px;
    }

    .am-footer-list a,
    .am-footer-list button {
        color: #94a3b8;
        text-decoration: none;
        background: none;
        border: none;
        padding: 0;
        margin: 0;
        width: auto;
        font-size: 0.88rem;
        font-family: inherit;
        cursor: pointer;
        text-align: left;
        transition: color 0.15s ease, transform 0.15s ease;
        display: inline-block;
    }

    .am-footer-list a:hover,
    .am-footer-list button:hover {
        color: #ffffff;
        transform: translateX(3px);
    }

    .am-footer-bottom {
        display: flex;
        justify-content: space-between;
        align-items: center;
        flex-wrap: wrap;
        gap: 12px;
        padding-top: 20px;
        font-size: 0.82rem;
        color: #64748b;
    }

    .am-footer-badge {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        color: #94a3b8;
        font-size: 0.8rem;
    }

    .am-footer-badge-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #22c55e;
        box-shadow: 0 0 0 3px rgba(34, 197, 94, 0.18);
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
        border: 1px solid rgba(255, 255, 255, 0.12);
        box-shadow: 0 14px 35px rgba(15, 23, 42, 0.35);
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
    <div class="container">
        <div class="am-footer-grid">
            <!-- Columna 1: Marca i contacte -->
            <div>
                <div class="am-footer-brand">
                    Borsa de Treball · Aula Magna
                </div>
                <p class="am-footer-desc">
                    Connectem talent amb empreses compromeses. Publica ofertes, gestiona candidatures i fes créixer el teu equip des d'un sol lloc.
                </p>
                <a href="mailto:oriolsubiros@gmail.com" class="am-footer-contact">
                    <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                        <polyline points="22,6 12,13 2,6"></polyline>
                    </svg>
                    oriolsubiros@gmail.com
                </a>
            </div>

            <!-- Columna 2: Plataforma -->
            <div>
                <h4 class="am-footer-title">Plataforma</h4>
                <ul class="am-footer-list">
                    <li><a href="/ofertes">Explorar ofertes</a></li>
                    <li><a href="/auth">Iniciar sessió / Registre</a></li>
                    <li><a href="/empresa">Espai Empreses</a></li>
                    <li><a href="/perfil">El meu perfil</a></li>
                </ul>
            </div>

            <!-- Columna 3: Legal i Privacitat -->
            <div>
                <h4 class="am-footer-title">Legal i Privacitat</h4>
                <ul class="am-footer-list">
                    <li><a href="/legal/avis_legal.php">Avís Legal</a></li>
                    <li><a href="/legal/privacitat.php">Política de Privacitat</a></li>
                    <li><a href="/legal/cookies.php">Política de Cookies</a></li>
                    <li><button type="button" onclick="obrirConfigCookies()">Configurar cookies</button></li>
                </ul>
            </div>
        </div>

        <div class="am-footer-bottom">
            <div>© <?= date('Y') ?> <strong>Aula Magna</strong>. Tots els drets reservats.</div>
            <div class="am-footer-badge">
                <span class="am-footer-badge-dot"></span>
                borsa.aulamagna.es
            </div>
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
                <div style="font-size: 0.8rem; color: var(--muted, #64748b);">Manteniment de sessió (<code>PHPSESSID</code>), seguretat i preferències de navegació.</div>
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