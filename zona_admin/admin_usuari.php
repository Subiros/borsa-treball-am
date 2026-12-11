<?php
require __DIR__ . '/../config.php';

// Només accessible per a l'administrador
if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$es_edicio = false;
$usuari_edit = [
    'id' => '',
    'nom' => '',
    'email' => '',
    'rol' => 'candidat'
];
$error = '';

// Si passem ?id=X per URL, carreguem les dades per editar
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id_edit = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT id, nom, email, rol FROM usuaris WHERE id = ?");
    $stmt->execute([$id_edit]);
    $trobat = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($trobat) {
        $es_edicio = true;
        $usuari_edit = $trobat;
    } else {
        header("Location: admin.php");
        exit;
    }
}

// Processar el formulari (Crear o Actualitzar)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['guardar_usuari'])) {
    $nom = trim($_POST['nom']);
    $email = trim($_POST['email']);
    $rol = $_POST['rol'];
    $password = $_POST['password'] ?? '';

    $rols_valids = ['candidat', 'empresa', 'admin'];

    if ($nom === '' || $email === '' || !in_array($rol, $rols_valids)) {
        $error = "Omple tots els camps obligatoris correctament.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "El format del correu electrònic no és vàlid.";
    } elseif (!$es_edicio && strlen($password) < 6) {
        $error = "Per crear un usuari nou, la contrasenya ha de tenir almenys 6 caràcters.";
    } elseif ($es_edicio && $password !== '' && strlen($password) < 6) {
        $error = "Si canvies la contrasenya, ha de tenir almenys 6 caràcters.";
    } else {
        // Comprovar que l'email no pertanyi a un altre usuari
        if ($es_edicio) {
            $stmtCheck = $pdo->prepare("SELECT id FROM usuaris WHERE email = ? AND id != ?");
            $stmtCheck->execute([$email, $usuari_edit['id']]);
        } else {
            $stmtCheck = $pdo->prepare("SELECT id FROM usuaris WHERE email = ?");
            $stmtCheck->execute([$email]);
        }

        if ($stmtCheck->fetch()) {
            $error = "Aquest correu electrònic ja està registrat per un altre usuari.";
        } else {
            if ($es_edicio) {
                if ($password !== '') {
                    $hash = password_hash($password, PASSWORD_DEFAULT);
                    $stmtUpd = $pdo->prepare("UPDATE usuaris SET nom = ?, email = ?, rol = ?, password = ? WHERE id = ?");
                    $stmtUpd->execute([$nom, $email, $rol, $hash, $usuari_edit['id']]);
                } else {
                    $stmtUpd = $pdo->prepare("UPDATE usuaris SET nom = ?, email = ?, rol = ? WHERE id = ?");
                    $stmtUpd->execute([$nom, $email, $rol, $usuari_edit['id']]);
                }
            } else {
                $hash = password_hash($password, PASSWORD_DEFAULT);
                $stmtIns = $pdo->prepare("INSERT INTO usuaris (nom, email, password, rol) VALUES (?, ?, ?, ?)");
                $stmtIns->execute([$nom, $email, $hash, $rol]);
            }

            header("Location: admin.php?ok=1");
            exit;
        }
    }

    // Mantenir dades al formulari si hi ha hagut error
    $usuari_edit['nom'] = $nom;
    $usuari_edit['email'] = $email;
    $usuari_edit['rol'] = $rol;
}
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $es_edicio ? 'Editar usuari' : 'Crear usuari' ?> - Admin</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">
    <div style="margin-bottom: 16px;">
        <a href="admin.php" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.88rem;">← Tornar al Panell Admin</a>
    </div>

    <div class="card" style="max-width: 600px;">
        <h1><?= $es_edicio ? 'Editar compte' : 'Crear nou usuari o empresa' ?></h1>
        <p class="subtitle">
            <?= $es_edicio ? 'Modifica les dades d\'accés o el rol d\'aquest compte.' : 'Dona d\'alta manualment un candidat, una empresa o un administrador.' ?>
        </p>

        <?php if ($error): ?>
            <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">Tipus de compte (Rol) *</label>
            <select name="rol" required>
                <option value="candidat" <?= $usuari_edit['rol'] === 'candidat' ? 'selected' : '' ?>>Candidat</option>
                <option value="empresa" <?= $usuari_edit['rol'] === 'empresa' ? 'selected' : '' ?>>Empresa</option>
                <option value="admin" <?= $usuari_edit['rol'] === 'admin' ? 'selected' : '' ?>>Administrador</option>
            </select>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">Nom complet o Nom de l'empresa *</label>
            <input type="text" name="nom" value="<?= htmlspecialchars($usuari_edit['nom']) ?>" placeholder="Ex: Joan Puig / Tech Tarragona SL" required>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">Correu electrònic *</label>
            <input type="email" name="email" value="<?= htmlspecialchars($usuari_edit['email']) ?>" placeholder="correu@exemple.com" required>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">
                Contrasenya <?= $es_edicio ? '(deixa-ho en blanc per mantenir l\'actual)' : '*' ?>
            </label>
            <input type="password" name="password" placeholder="<?= $es_edicio ? 'Nova contrasenya (opcional)' : 'Mínim 6 caràcters' ?>" <?= $es_edicio ? '' : 'required' ?>>

            <div style="display: flex; gap: 10px; margin-top: 8px; flex-wrap: wrap;">
                <button type="submit" name="guardar_usuari">
                    <?= $es_edicio ? 'Guardar canvis' : 'Crear compte' ?>
                </button>
                <a href="admin.php" class="btn btn-outline">Cancel·lar</a>
            </div>
        </form>
    </div>
</div>

</body>
</html>