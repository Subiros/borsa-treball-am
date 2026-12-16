<?php
$pagina_actual = basename($_SERVER['PHP_SELF']);
?>
<link rel="icon" type="image/jpg" href="/favicon.jpg">
<header>
    <div class="container">
        <a href="/index" class="logo">Borsa de Treball: Aula Magna</a>
        <nav>
            <a href="/ofertes" class="<?= ($pagina_actual === 'index.php' || $pagina_actual === 'oferta.php') ? 'active' : '' ?>">Ofertes</a>

            <?php if (isset($_SESSION['usuari_id'])): ?>
                <?php if ($_SESSION['rol'] === 'admin'): ?>
                    <a href="/admin" class="<?= ($pagina_actual === 'admin.php' || $pagina_actual === 'admin_usuari.php' || $pagina_actual === 'admin_correu.php') ? 'active' : '' ?>" style="font-weight: 600;">Panell Admin</a>
                <?php elseif ($_SESSION['rol'] === 'empresa'): ?>
                    <a href="/empresa" class="<?= ($pagina_actual === 'empresa.php' || $pagina_actual === 'gestionar_oferta.php') ? 'active' : '' ?>">Panell Empresa</a>
                    <a href="/zona_empresa/editar_perfil_empresa.php" class="<?= ($pagina_actual === 'editar_perfil_empresa.php' || $pagina_actual === 'perfil_empresa.php') ? 'active' : '' ?>">Perfil Empresa</a>
                <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                    <a href="/perfil" class="nav-profile <?= $pagina_actual === 'perfil.php' ? 'active' : '' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        Perfil
                    </a>
                <?php endif; ?>

                <?php include __DIR__ . '/notificacions_widget.php'; ?>
                <a href="/logout">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
            <?php else: ?>
                <a href="/auth" class="<?= $pagina_actual === 'auth.php' ? 'active' : '' ?>">Accedir / Registrar-se</a>
            <?php endif; ?>

            <span class="nav-sliding-line" id="nav-sliding-line"></span>
        </nav>
    </div>
</header>

<script>
document.addEventListener('DOMContentLoaded', () => {
    const nav = document.querySelector('header nav');
    const linia = document.getElementById('nav-sliding-line');
    if (!nav || !linia) return;

    const enllacos = Array.from(nav.querySelectorAll(':scope > a'));
    const actiu = nav.querySelector(':scope > a.active');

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
            linia.offsetHeight; // Força repintat perquè la següent transició s'animi
            linia.style.transition = '';
        }
    }

    // 1. Recuperar posició anterior si venim d'un clic al menú
    const posAnterior = sessionStorage.getItem('nav_line_prev');
    if (posAnterior && actiu) {
        try {
            const { left, width } = JSON.parse(posAnterior);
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

    // 2. Guardar la posició en clicar per fer el desplaçament continu en carregar la següent pàgina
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