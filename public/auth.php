<?php
require __DIR__ . '/../config.php';
$missatge = '';
$vista = 'login'; // Per defecte només es mostra iniciar sessió
$redirect = $_GET['redirect'] ?? $_POST['redirect'] ?? '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // REGISTRE
    if (isset($_POST['registre'])) {
        $vista = 'registre'; // Si falla, mantenim obert el registre
        $nom = trim($_POST['nom']);
        $email = trim($_POST['email']);
        $pass1 = $_POST['password'];
        $pass2 = $_POST['password_confirm'];
        $rol = $_POST['rol'];

        if (empty($_POST['accepto_privacitat'])) {
            $missatge = "Has d'acceptar la Política de Privacitat i l'Avís Legal per crear un compte.";
        } elseif ($pass1 !== $pass2) {
            $missatge = "Les contrasenyes no coincideixen.";
        } else {
            $password = password_hash($pass1, PASSWORD_DEFAULT);
            try {
                $stmt = $pdo->prepare("INSERT INTO usuaris (nom, email, password, rol) VALUES (?, ?, ?, ?)");
                $stmt->execute([$nom, $email, $password, $rol]);
                $missatge = "Compte creat! Ja pots iniciar sessió.";
                $vista = 'login'; // Compte creat: tornem al login
            } catch (PDOException $e) {
                $missatge = "Aquest correu electrònic ja està registrat.";
            }
        }
    }

    // LOGIN
    if (isset($_POST['login'])) {
        $vista = 'login';
        $identificador = trim($_POST['email']); // Pot ser correu o nom d'usuari
        $password = $_POST['password'];

        $stmt = $pdo->prepare("SELECT * FROM usuaris WHERE email = ? OR nom = ? LIMIT 1");
        $stmt->execute([$identificador, $identificador]);
        $usuari = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($usuari && password_verify($password, $usuari['password'])) {
            $_SESSION['usuari_id'] = $usuari['id'];
            $_SESSION['nom'] = $usuari['nom'];
            $_SESSION['rol'] = $usuari['rol'];
            if (!empty($usuari['foto_perfil'])) {
                $_SESSION['foto_perfil'] = $usuari['foto_perfil'];
            }

            // Si l'admin ha forçat el canvi de contrasenya, l'obliguem a canviar-la abans d'entrar
            if ((int)($usuari['forcar_canvi_password'] ?? 0) === 1) {
                $_SESSION['forcar_canvi_password'] = true;
                header("Location: /auth/canviar_password.php");
                exit;
            } else {
                unset($_SESSION['forcar_canvi_password']);
            }

            // Validar que el redirect sigui una ruta interna segura (comenci per / i no per //)
            $te_redirect_valid = ($redirect !== '' && str_starts_with($redirect, '/') && !str_starts_with($redirect, '//'));

            if ($usuari['rol'] === 'admin') {
                header("Location: " . ($te_redirect_valid ? $redirect : '/admin'));
            } elseif ($te_redirect_valid) {
                header("Location: " . $redirect);
            } elseif ($usuari['rol'] === 'empresa') {
                header("Location: /empresa");
            } else {
                header("Location: /ofertes");
            }
            exit;
        } else {
            $missatge = "Correu, nom o contrasenya incorrectes.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Accés - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">

    <style>
        body.auth-page {
            position: relative;
            min-height: 100vh;
            min-height: 100dvh;
            background-color: #10213b;
            overflow-x: hidden;
        }

        /* Contenidor fix a pantalla completa */
        .auth-bg-wrapper {
            position: fixed;
            inset: 0;
            z-index: -1;
            overflow: hidden;
            pointer-events: none;
        }

        /* Imatge de fons amb moviment suau continu */
        .auth-bg-image {
            position: absolute;
            inset: -4%;
            background-size: cover;
            background-position: center center;
            background-repeat: no-repeat;
            animation: kenBurnsAuth 22s ease-in-out infinite alternate;
            will-change: transform;
        }

        /* Pantalla blava per sobre de la imatge amb respiració suau */
        .auth-bg-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(
                135deg,
                rgba(16, 33, 59, 0.84) 0%,
                rgba(23, 47, 83, 0.76) 50%,
                rgba(16, 33, 59, 0.88) 100%
            );
            backdrop-filter: blur(2px);
            -webkit-backdrop-filter: blur(2px);
            animation: overlayPulse 10s ease-in-out infinite alternate;
        }

        /* Ajustos visuals de la capçalera i la targeta sobre el fons blau */
        body.auth-page header {
            background: rgba(16, 33, 59, 0.55);
            backdrop-filter: blur(8px);
            -webkit-backdrop-filter: blur(8px);
            border-bottom: 1px solid rgba(255, 255, 255, 0.12);
        }
        body.auth-page header .logo,
        body.auth-page header nav a {
            color: #ffffff;
        }
        body.auth-page .card {
            box-shadow: 0 22px 55px rgba(0, 0, 0, 0.35);
            border: 1px solid rgba(255, 255, 255, 0.15);
            animation: cardAppear 0.55s ease both;
        }

        @keyframes kenBurnsAuth {
            0% {
                transform: scale(1) translate3d(0, 0, 0);
            }
            100% {
                transform: scale(1.09) translate3d(-1.5%, -1%, 0);
            }
        }

        @keyframes overlayPulse {
            0% {
                opacity: 0.94;
            }
            100% {
                opacity: 1;
            }
        }

        @keyframes cardAppear {
            from {
                opacity: 0;
                transform: translateY(16px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @media (prefers-reduced-motion: reduce) {
            .auth-bg-image,
            .auth-bg-overlay,
            body.auth-page .card {
                animation: none !important;
            }
        }
    </style>
</head>

<body class="auth-page">
    <!-- Fons dinàmic amb imatge + capa blava Aula Magna -->
    <div class="auth-bg-wrapper" aria-hidden="true">
        <div class="auth-bg-image" style="background-image: url('/assets/img/fons-login.jpg');"></div>
        <div class="auth-bg-overlay"></div>
    </div>

    <!-- Línia de càrrega -->
    <div id="loading-bar"></div>

    <header>
        <div class="container">
            <a href="/inici" class="logo">Inicia Sessió a la Borsa</a>
            <nav><a href="/ofertes">Tornar a les ofertes</a></nav>
        </div>
    </header>

    <div class="container" style="max-width: 440px;">
        <?php if ($missatge): ?>
            <div class="alert"><?= htmlspecialchars($missatge) ?></div>
        <?php endif; ?>

        <!-- FORMULARI LOGIN -->
        <div id="form-login" class="card" style="display: <?= $vista === 'login' ? 'block' : 'none' ?>;">
            <h2>Iniciar Sessió</h2>
            <p class="subtitle">Entra amb el teu compte.</p>
            <form method="POST" onsubmit="iniciarCarrega(this)">
                <input type="hidden" name="redirect" value="<?= htmlspecialchars($redirect) ?>">
                <input type="text" name="email" placeholder="Correu electrònic o nom" required>
                <input type="password" name="password" placeholder="Contrasenya" required>
                <button type="submit" name="login" style="width: 100%;">Entrar</button>
            </form>
            <p style="text-align: center; margin-top: 18px; font-size: 0.9rem; color: var(--muted);">
                No tens compte? <a href="#" onclick="mostrarVista('registre'); return false;"
                    style="color: var(--text); font-weight: 600;">Registra't</a>
            </p>
        </div>

        <!-- FORMULARI REGISTRE -->
        <div id="form-registre" class="card" style="display: <?= $vista === 'registre' ? 'block' : 'none' ?>;">
            <h2>Crear un Compte</h2>
            <p class="subtitle">Registra't com a candidat o empresa.</p>
            <form method="POST" onsubmit="return validarIEnviarRegistre(this)">
                <select name="rol" required>
                    <option value="candidat">Sóc un Candidat (busco feina)</option>
                    <option value="empresa">Sóc una Empresa (publico ofertes)</option>
                </select>
                <input type="text" name="nom" placeholder="El teu nom o nom de l'empresa" required>
                <input type="email" name="email" placeholder="Correu electrònic" required>
                <input type="password" name="password" id="pass1" placeholder="Contrasenya" required>
                <input type="password" name="password_confirm" id="pass2" placeholder="Repeteix la contrasenya"
                    required>
                <label style="display: flex; align-items: flex-start; gap: 10px; font-size: 0.88rem; color: var(--text, #334155); margin: 12px 0 16px; cursor: pointer; line-height: 1.4;">
                    <input type="checkbox" name="accepto_privacitat" value="1" required style="width: auto; margin: 3px 0 0; flex-shrink: 0;">
                    <span>
                        He llegit i accepto la
                        <a href="/legal/privacitat.php" target="_blank" style="color: var(--brand, #10213b); font-weight: 600; text-decoration: underline;">Política de Privacitat</a>
                        i l'<a href="/legal/avis_legal.php" target="_blank" style="color: var(--brand, #10213b); font-weight: 600; text-decoration: underline;">Avís Legal</a>.
                    </span>
                </label>
                <button type="submit" name="registre" style="width: 100%;">Registrar-me</button>
            </form>
            <p style="text-align: center; margin-top: 18px; font-size: 0.9rem; color: var(--muted);">
                Ja tens compte? <a href="#" onclick="mostrarVista('login'); return false;"
                    style="color: var(--text); font-weight: 600;">Inicia sessió</a>
            </p>
        </div>
    </div>

    <script>
        // Canvia entre el formulari de login i el de registre
        function mostrarVista(vista) {
            document.getElementById('form-login').style.display = (vista === 'login') ? 'block' : 'none';
            document.getElementById('form-registre').style.display = (vista === 'registre') ? 'block' : 'none';
        }

        // Activa la línia de càrrega superior
        function iniciarCarrega(form) {
            const bar = document.getElementById('loading-bar');
            bar.style.width = '75%';
            const btn = form.querySelector('button[type="submit"]');
            if (btn) {
                btn.style.opacity = '0.7';
            }
        }

        // Comprova que les contrasenyes coincideixin abans d'activar la càrrega i enviar
        function validarIEnviarRegistre(form) {
            const p1 = document.getElementById('pass1').value;
            const p2 = document.getElementById('pass2').value;
            if (p1 !== p2) {
                alert("Les contrasenyes no coincideixen.");
                return false;
            }
            iniciarCarrega(form);
            return true;
        }
    </script>

</body>

</html>