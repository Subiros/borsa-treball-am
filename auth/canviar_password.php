<?php
require __DIR__ . '/../config.php';

// Si no ha iniciat sessió, l'enviem al login
if (!isset($_SESSION['usuari_id'])) {
    header("Location: /auth");
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_password'])) {
    $pass1 = $_POST['password_nova'] ?? '';
    $pass2 = $_POST['password_confirm'] ?? '';

    if (strlen($pass1) < 6) {
        $error = "La nova contrasenya ha de tenir almenys 6 caràcters.";
    } elseif ($pass1 !== $pass2) {
        $error = "Les contrasenyes no coincideixen.";
    } else {
        $hash = password_hash($pass1, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare("
            UPDATE usuaris
            SET password = ?, forcar_canvi_password = 0
            WHERE id = ?
        ");
        $stmt->execute([$hash, (int)$_SESSION['usuari_id']]);

        // Desactivem el bloqueig de sessió
        unset($_SESSION['forcar_canvi_password']);

        // Redirigim segons el rol (igual que a auth.php)
        if ($_SESSION['rol'] === 'admin') {
            header("Location: /admin");
        } elseif ($_SESSION['rol'] === 'empresa') {
            header("Location: /empresa");
        } else {
            header("Location: /ofertes");
        }
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Canviar contrasenya - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        body.auth-page {
            position: relative;
            min-height: 100vh;
            min-height: 100dvh;
            background-color: #10213b;
            overflow-x: hidden;
        }

        .auth-bg-wrapper {
            position: fixed;
            inset: 0;
            z-index: -1;
            overflow: hidden;
            pointer-events: none;
        }

        .auth-bg-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg,
                    rgba(16, 33, 59, 0.92) 0%,
                    rgba(23, 47, 83, 0.85) 50%,
                    rgba(16, 33, 59, 0.95) 100%);
        }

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
        }
    </style>
</head>

<body class="auth-page">
    <div class="auth-bg-wrapper" aria-hidden="true">
        <div class="auth-bg-overlay"></div>
    </div>

    <header>
        <div class="container">
            <a href="/inici" class="logo">Aula Magna · Seguretat</a>
            <nav><a href="/logout.php">Tancar sessió</a></nav>
        </div>
    </header>

    <div class="container" style="max-width: 440px; margin-top: 40px;">
        <?php if ($error): ?>
            <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <div class="card">
            <h2>Canvi de contrasenya obligatori</h2>
            <p class="subtitle">
                Has iniciat sessió amb una contrasenya temporal. Per seguretat, tria la teva nova contrasenya abans de continuar.
            </p>
            <form method="POST">
                <input type="password" name="password_nova" placeholder="Nova contrasenya (mínim 6 caràcters)" minlength="6" required autocomplete="new-password">
                <input type="password" name="password_confirm" placeholder="Repeteix la nova contrasenya" minlength="6" required autocomplete="new-password">
                <button type="submit" name="guardar_password" style="width: 100%; margin-top: 8px;">Guardar i entrar</button>
            </form>
        </div>
    </div>
</body>

</html>