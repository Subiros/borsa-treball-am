<?php
$pagina_actual = basename($_SERVER['PHP_SELF']);

// Comprovar en temps real si l'empresa té el Dashboard Intel·ligent actiu
$te_dashboard_ia = false;
if (isset($_SESSION['usuari_id'], $_SESSION['rol']) && $_SESSION['rol'] === 'empresa' && isset($pdo)) {
    $stmtFeatHeader = $pdo->prepare("SELECT feat_dashboard_inteligent FROM usuaris WHERE id = ?");
    $stmtFeatHeader->execute([(int)$_SESSION['usuari_id']]);
    $te_dashboard_ia = ((int)$stmtFeatHeader->fetchColumn() === 1);
    $_SESSION['feat_dashboard_inteligent'] = $te_dashboard_ia ? 1 : 0;
}
?>
<link rel="icon" type="image/jpg" href="/favicon.jpg">
<style>
    header.am-header {
        background: #10213b;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        padding: 14px 0;
        position: sticky;
        top: 0;
        z-index: 999;
    }

    header.am-header .container {
        max-width: 1240px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 14px;
    }

    header.am-header .logo {
        color: #ffffff;
        font-size: 1.1rem;
        font-weight: 700;
        letter-spacing: -0.01em;
        text-decoration: none;
        white-space: nowrap;
        flex-shrink: 0;
    }

    header.am-header nav {
        position: relative;
        display: flex;
        align-items: center;
        gap: 20px;
        flex-wrap: wrap;
    }

    header.am-header nav > a {
        color: rgba(255, 255, 255, 0.8);
        text-decoration: none;
        font-size: 0.9rem;
        font-weight: 500;
        white-space: nowrap;
        padding: 6px 0;
        transition: color 0.15s ease;
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    header.am-header nav > a:hover,
    header.am-header nav > a.active {
        color: #ffffff;
    }

    header.am-header nav > a.nav-logout {
        color: #ffffff;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.18);
        padding: 5px 12px;
        border-radius: 6px;
        font-size: 0.85rem;
        transition: background 0.15s ease;
    }

    header.am-header nav > a.nav-logout:hover {
        background: rgba(255, 255, 255, 0.16);
    }

    header.am-header .nav-sliding-line {
        position: absolute;
        bottom: -2px;
        left: 0;
        height: 2px;
        background: #ffffff;
        opacity: 0;
        pointer-events: none;
        transition: transform 0.22s ease, width 0.22s ease, opacity 0.2s ease;
    }

    @media (min-width: 860px) {
        header.am-header .container,
        header.am-header nav {
            flex-wrap: nowrap;
        }
    }
</style>

<header class="am-header">
    <div class="container">
        <a href="/index" class="logo">Borsa de Treball · Aula Magna</a>
        <nav>
            <a href="/ofertes" class="<?= ($pagina_actual === 'index.php' || $pagina_actual === 'oferta.php') ? 'active' : '' ?>">Ofertes</a>

            <?php if (isset($_SESSION['usuari_id'])): ?>
                <?php if ($_SESSION['rol'] === 'admin'): ?>
                    <a href="/admin" class="<?= ($pagina_actual === 'admin.php' || $pagina_actual === 'admin_usuari.php' || $pagina_actual === 'admin_correu.php') ? 'active' : '' ?>" style="font-weight: 600;">Panell Admin</a>
                    <a href="/gestio_administrador_base_de_dades.php" class="<?= $pagina_actual === 'gestio_administrador_base_de_dades.php' ? 'active' : '' ?>">Gestor BD</a>
                <?php elseif ($_SESSION['rol'] === 'empresa'): ?>
                    <a href="/empresa" class="<?= ($pagina_actual === 'empresa.php' || $pagina_actual === 'gestionar_oferta.php') ? 'active' : '' ?>">Panell Empresa</a>
                    <a href="/zona_empresa/editar_perfil_empresa.php" class="<?= ($pagina_actual === 'editar_perfil_empresa.php' || $pagina_actual === 'perfil_empresa.php') ? 'active' : '' ?>">Perfil Empresa</a>
                    <?php if ($te_dashboard_ia): ?>
                        <a href="/zona_empresa/dashboard_inteligent.php" class="<?= $pagina_actual === 'dashboard_inteligent.php' ? 'active' : '' ?>" style="font-weight: 600;">Dashboard IA ★</a>
                    <?php endif; ?>
                <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                    <a href="/perfil" class="nav-profile <?= $pagina_actual === 'perfil.php' ? 'active' : '' ?>">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                            <circle cx="12" cy="7" r="4"></circle>
                        </svg>
                        Perfil
                    </a>
                <?php endif; ?>

                <?php include __DIR__ . '/notificacions_widget.php'; ?>
                <a href="/logout" class="nav-logout">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
            <?php else: ?>
                <a href="/auth" class="<?= $pagina_actual === 'auth.php' ? 'active' : '' ?>">Accedir / Registrar-se</a>
            <?php endif; ?>

            <span class="nav-sliding-line" id="nav-sliding-line"></span>
        </nav>
    </div>
</header>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const nav = document.querySelector('header.am-header nav');
        const linia = document.getElementById('nav-sliding-line');
        if (!nav || !linia) return;

        const enllacos = Array.from(nav.querySelectorAll(':scope > a:not(.nav-logout)'));
        const actiu = nav.querySelector(':scope > a.active:not(.nav-logout)');

        function moureLinia(el, animar = true) {
            if (!el) {
                linia.style.opacity = '0';
                return;
            }
            const navRect = nav.getBoundingClientRect();
            const elRect = el.getBoundingClientRect();
            const esquerra = elRect.left - navRect.left;
            const amplada = elRect.width;

            if (!animar) {
                linia.style.transition = 'none';
            }
            linia.style.width = amplada + 'px';
            linia.style.transform = `translateX(${esquerra}px)`;
            linia.style.opacity = '1';

            if (!animar) {
                linia.offsetHeight;
                linia.style.transition = '';
            }
        }

        const posAnterior = sessionStorage.getItem('nav_line_prev');
        if (posAnterior && actiu) {
            try {
                const {
                    left,
                    width
                } = JSON.parse(posAnterior);
                linia.style.transition = 'none';
                linia.style.width = width + 'px';
                linia.style.transform = `translateX(${left}px)`;
                linia.style.opacity = '1';
                linia.offsetHeight;
                linia.style.transition = '';
                sessionStorage.removeItem('nav_line_prev');

                requestAnimationFrame(() => moureLinia(actiu, true));
            } catch (e) {
                moureLinia(actiu, false);
            }
        } else {
            moureLinia(actiu, false);
        }

        enllacos.forEach(link => {
            link.addEventListener('click', () => {
                const origen = actiu || link;
                const navRect = nav.getBoundingClientRect();
                const orRect = origen.getBoundingClientRect();
                sessionStorage.setItem('nav_line_prev', JSON.stringify({
                    left: orRect.left - navRect.left,
                    width: orRect.width
                }));
            });

            link.addEventListener('mouseenter', () => moureLinia(link, true));
        });

        nav.addEventListener('mouseleave', () => moureLinia(actiu, true));
        window.addEventListener('resize', () => moureLinia(actiu, false));
    });
</script>