<?php
require __DIR__ . '/../config.php';

// Només accessible per a l'administrador
if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'admin') {
    header("Location: index.php");
    exit;
}

function generarContrasenyaTemporal(int $longitud = 10): string {
    $caracters = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#';
    $pass = '';
    $max = strlen($caracters) - 1;
    for ($i = 0; $i < $longitud; $i++) {
        $pass .= $caracters[random_int(0, $max)];
    }
    return $pass;
}

function enviarCorreuCredencials(string $email, string $nom, string $password_plana, bool $es_edicio): bool {
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $esquema = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $url_acces = $esquema . '://' . $host . '/auth';

    $assumpte = $es_edicio
        ? 'Nova contrasenya temporal - Aula Magna'
        : 'Benvingut/da a Aula Magna - Les teves credencials';

    $missatge = "Hola $nom,\n\n"
              . ($es_edicio
                    ? "L'administrador ha restablert la teva contrasenya al portal Aula Magna.\n\n"
                    : "S'ha creat el teu compte al portal Aula Magna.\n\n")
              . "Usuari (correu): $email\n"
              . "Contrasenya temporal: $password_plana\n\n"
              . "Quan iniciïs sessió, el sistema et demanarà obligatòriament que la canviïs per una de pròpia.\n\n"
              . "Accedeix aquí: $url_acces\n";

    $headers = "From: no-reply@$host\r\n"
             . "Content-Type: text/plain; charset=UTF-8\r\n";

    // Si ja tens PHPMailer configurat, substitueix aquesta línia per la teva crida SMTP
    return @mail($email, $assumpte, $missatge, $headers);
}

$es_edicio = false;
$usuari_edit = [
    'id' => '',
    'nom' => '',
    'email' => '',
    'rol' => 'candidat',
    'verificada' => 0,
    'feat_dashboard_inteligent' => 0,
    'data_activacio_pro' => null,
    'forcar_canvi_password' => 0
];
$error = '';

// Si passem ?id=X per URL, carreguem les dades per editar
if (isset($_GET['id']) && is_numeric($_GET['id'])) {
    $id_edit = (int)$_GET['id'];
    $stmt = $pdo->prepare("SELECT id, nom, email, rol, verificada, feat_dashboard_inteligent, data_activacio_pro, forcar_canvi_password FROM usuaris WHERE id = ?");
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
    $forcar_canvi = isset($_POST['forcar_canvi_password']) ? 1 : 0;

    // Només tenim en compte les funcions d'empresa si el rol és 'empresa'
    $feat_dashboard = ($rol === 'empresa' && isset($_POST['feat_dashboard_inteligent'])) ? 1 : 0;
    $pla_empresa = ($feat_dashboard === 1) ? 'pro' : 'gratuit';

    $rols_valids = ['candidat', 'empresa', 'admin'];

    if ($nom === '' || $email === '' || !in_array($rol, $rols_valids)) {
        $error = "Omple tots els camps obligatoris correctament.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "El format del correu electrònic no és vàlid.";
    } elseif (!$es_edicio && $forcar_canvi === 0 && strlen($password) < 6) {
        $error = "Per crear un usuari nou, la contrasenya ha de tenir almenys 6 caràcters (o marca 'Forçar contrasenya nova').";
    } elseif ($es_edicio && $forcar_canvi === 0 && $password !== '' && strlen($password) < 6) {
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
            $password_temporal_enviada = null;
            if ($forcar_canvi === 1) {
                $password_temporal_enviada = generarContrasenyaTemporal(10);
                $hash = password_hash($password_temporal_enviada, PASSWORD_DEFAULT);
            } elseif ($password !== '') {
                $hash = password_hash($password, PASSWORD_DEFAULT);
            } else {
                $hash = null;
            }

            if ($es_edicio) {
                if ($hash !== null) {
                    $stmtUpd = $pdo->prepare("
                        UPDATE usuaris
                        SET nom = ?,
                            email = ?,
                            rol = ?,
                            password = ?,
                            forcar_canvi_password = ?,
                            pla_empresa = ?,
                            feat_dashboard_inteligent = ?,
                            data_activacio_pro = IF(? = 1 AND data_activacio_pro IS NULL, NOW(), IF(? = 0, NULL, data_activacio_pro))
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([
                        $nom, $email, $rol, $hash, $forcar_canvi,
                        $pla_empresa, $feat_dashboard, $feat_dashboard, $feat_dashboard,
                        $usuari_edit['id']
                    ]);
                } else {
                    $stmtUpd = $pdo->prepare("
                        UPDATE usuaris
                        SET nom = ?,
                            email = ?,
                            rol = ?,
                            pla_empresa = ?,
                            feat_dashboard_inteligent = ?,
                            data_activacio_pro = IF(? = 1 AND data_activacio_pro IS NULL, NOW(), IF(? = 0, NULL, data_activacio_pro))
                        WHERE id = ?
                    ");
                    $stmtUpd->execute([
                        $nom, $email, $rol,
                        $pla_empresa, $feat_dashboard, $feat_dashboard, $feat_dashboard,
                        $usuari_edit['id']
                    ]);
                }
            } else {
                $data_pro = ($feat_dashboard === 1) ? date('Y-m-d H:i:s') : null;
                $stmtIns = $pdo->prepare("
                    INSERT INTO usuaris (nom, email, password, rol, forcar_canvi_password, pla_empresa, feat_dashboard_inteligent, data_activacio_pro)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmtIns->execute([$nom, $email, $hash, $rol, $forcar_canvi, $pla_empresa, $feat_dashboard, $data_pro]);
            }

            if ($password_temporal_enviada !== null) {
                enviarCorreuCredencials($email, $nom, $password_temporal_enviada, $es_edicio);
            }

            header("Location: admin.php?ok=1");
            exit;
        }
    }

    // Mantenir dades al formulari si hi ha hagut error
    $usuari_edit['nom'] = $nom;
    $usuari_edit['email'] = $email;
    $usuari_edit['rol'] = $rol;
    $usuari_edit['feat_dashboard_inteligent'] = $feat_dashboard;
    $usuari_edit['forcar_canvi_password'] = $forcar_canvi;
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

    <div class="card" style="max-width: 640px;">
        <h1><?= $es_edicio ? 'Editar compte' : 'Crear nou usuari o empresa' ?></h1>
        <p class="subtitle">
            <?= $es_edicio ? 'Modifica les dades d\'accés, el rol o les funcionalitats de pagament d\'aquest compte.' : 'Dona d\'alta manualment un candidat, una empresa o un administrador.' ?>
        </p>

        <?php if ($error): ?>
            <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST">
            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">Tipus de compte (Rol) *</label>
            <select name="rol" id="select-rol" required onchange="actualitzarSeccioEmpresa()">
                <option value="candidat" <?= $usuari_edit['rol'] === 'candidat' ? 'selected' : '' ?>>Candidat</option>
                <option value="empresa" <?= $usuari_edit['rol'] === 'empresa' ? 'selected' : '' ?>>Empresa</option>
                <option value="admin" <?= $usuari_edit['rol'] === 'admin' ? 'selected' : '' ?>>Administrador</option>
            </select>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">Nom complet o Nom de l'empresa *</label>
            <input type="text" name="nom" value="<?= htmlspecialchars($usuari_edit['nom']) ?>" placeholder="Ex: Joan Puig / Tech Tarragona SL" required>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;">Correu electrònic *</label>
            <input type="email" name="email" value="<?= htmlspecialchars($usuari_edit['email']) ?>" placeholder="correu@exemple.com" required>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 4px;" id="label-password">
                Contrasenya <?= $es_edicio ? '(deixa-ho en blanc per mantenir l\'actual)' : '*' ?>
            </label>
            <input type="password" name="password" id="input-password" placeholder="<?= $es_edicio ? 'Nova contrasenya (opcional)' : 'Mínim 6 caràcters' ?>" <?= $es_edicio ? '' : 'required' ?>>

            <!-- OPCIÓ FORÇAR CONTRASENYA -->
            <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; background: #f8fafc; border: 1px solid #cbd5e1; padding: 12px 14px; border-radius: 8px; margin: 4px 0 18px;">
                <input type="checkbox" name="forcar_canvi_password" id="chk-forcar-password" value="1"
                       onchange="actualitzarCampPassword()"
                       style="width: auto; margin-top: 3px;">
                <div>
                    <strong style="display: block; color: #10213b; font-size: 0.92rem;">Forçar canvi de contrasenya i enviar per correu</strong>
                    <span style="font-size: 0.83rem; color: var(--muted);">
                        Es generarà una contrasenya temporal automàtica, s'enviarà per correu electrònic a l'usuari i se l'obligarà a canviar-la la propera vegada que iniciï sessió.
                    </span>
                </div>
            </label>

            <!-- SECCIÓ EXCLUSIVA PER A EMPRESES (PERFIL I FUNCIONALITATS DE PAGAMENT) -->
            <div id="bloc-opcions-empresa" style="display: <?= $usuari_edit['rol'] === 'empresa' ? 'block' : 'none' ?>; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 10px; padding: 18px; margin: 18px 0;">
                <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 12px;">
                    <div>
                        <span style="background: #10213b; color: #fff; font-size: 0.72rem; font-weight: 700; padding: 3px 9px; border-radius: 999px; text-transform: uppercase; letter-spacing: 0.04em;">
                            Mòduls de Pagament (PRO)
                        </span>
                        <h3 style="margin: 6px 0 2px; font-size: 1.05rem;">Funcionalitats contractades</h3>
                    </div>

                    <?php if ($es_edicio && $usuari_edit['rol'] === 'empresa'): ?>
                        <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                            <a href="/zona_empresa/perfil_empresa.php?id=<?= (int)$usuari_edit['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.82rem;">
                                Veure perfil públic
                            </a>
                            <a href="/zona_empresa/dashboard_inteligent.php?empresa_id=<?= (int)$usuari_edit['id'] ?>" target="_blank" class="btn btn-outline" style="padding: 6px 12px; font-size: 0.82rem;">
                                Previsualitzar Dashboard IA
                            </a>
                        </div>
                    <?php endif; ?>
                </div>

                <label style="display: flex; align-items: flex-start; gap: 10px; cursor: pointer; background: #ffffff; border: 1px solid var(--border); padding: 12px 14px; border-radius: 8px; margin: 0;">
                    <input type="checkbox" name="feat_dashboard_inteligent" value="1"
                           <?= ((int)($usuari_edit['feat_dashboard_inteligent'] ?? 0) === 1) ? 'checked' : '' ?>
                           style="width: auto; margin-top: 3px;">
                    <div>
                        <strong style="display: block; color: #10213b;">★ Dashboard Intel·ligent</strong>
                        <span style="font-size: 0.85rem; color: var(--muted);">
                            Activa l'accés a mètriques de conversió, ràtios per oferta i recomanacions automàtiques per a aquesta empresa.
                            <?php if (!empty($usuari_edit['data_activacio_pro'])): ?>
                                <br><em>Activat el: <?= date('d/m/Y H:i', strtotime($usuari_edit['data_activacio_pro'])) ?></em>
                            <?php endif; ?>
                        </span>
                    </div>
                </label>
            </div>

            <div style="display: flex; gap: 10px; margin-top: 12px; flex-wrap: wrap;">
                <button type="submit" name="guardar_usuari">
                    <?= $es_edicio ? 'Guardar canvis' : 'Crear compte' ?>
                </button>
                <a href="admin.php" class="btn btn-outline">Cancel·lar</a>
            </div>
        </form>
    </div>
</div>

<script>
const esEdicio = <?= $es_edicio ? 'true' : 'false' ?>;

function actualitzarSeccioEmpresa() {
    const rol = document.getElementById('select-rol').value;
    const bloc = document.getElementById('bloc-opcions-empresa');
    if (bloc) {
        bloc.style.display = (rol === 'empresa') ? 'block' : 'none';
    }
}

function actualitzarCampPassword() {
    const chk = document.getElementById('chk-forcar-password');
    const input = document.getElementById('input-password');
    if (chk.checked) {
        input.value = '';
        input.disabled = true;
        input.required = false;
        input.placeholder = 'Es generarà automàticament i s\'enviarà per correu';
    } else {
        input.disabled = false;
        input.required = !esEdicio;
        input.placeholder = esEdicio ? 'Nova contrasenya (opcional)' : 'Mínim 6 caràcters';
    }
}
</script>

</body>
</html>