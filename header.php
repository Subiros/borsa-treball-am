<?php
$pagina_actual = basename($_SERVER['PHP_SELF']);
?>
<header>
    <div class="container">
        <a href="index.php" class="logo">Borsa de Treball: Aula Magna</a>
        <nav>
            <a href="index.php" class="<?= ($pagina_actual === 'index.php' || $pagina_actual === 'oferta.php') ? 'active' : '' ?>">Ofertes</a>

            <?php if (isset($_SESSION['usuari_id'])): ?>
                <?php if ($_SESSION['rol'] === 'admin'): ?>
                    <a href="admin.php" class="<?= $pagina_actual === 'admin.php' ? 'active' : '' ?>" style="font-weight: 600;">Panell Admin</a>
                <?php elseif ($_SESSION['rol'] === 'empresa'): ?>
                    <a href="empresa.php" class="<?= ($pagina_actual === 'empresa.php' || $pagina_actual === 'gestionar_oferta.php') ? 'active' : '' ?>">Panell Empresa</a>
                <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                    <a href="perfil.php" class="nav-profile <?= $pagina_actual === 'perfil.php' ? 'active' : '' ?>">
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>
                        Perfil
                    </a>
                <?php endif; ?>

                <?php include 'notificacions_widget.php'; ?>
                <a href="logout.php">Sortir (<?= htmlspecialchars($_SESSION['nom']) ?>)</a>
            <?php else: ?>
                <a href="auth.php" class="<?= $pagina_actual === 'auth.php' ? 'active' : '' ?>">Accedir / Registrar-se</a>
            <?php endif; ?>
        </nav>
    </div>
</header>