<?php
require 'config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
    header("Location: auth.php");
    exit;
}

$candidat_id = $_SESSION['usuari_id'];
$missatge = '';
$tipus_msg = 'info';

// Funció per comptar paraules
function comptarParaules($text)
{
    $net = trim(preg_replace('/\s+/', ' ', $text));
    return $net === '' ? 0 : count(explode(' ', $net));
}

// PROCESSAR FORMULARIS
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // 1. ACTUALITZAR DADES BÀSIQUES I FOTO DE PERFIL
    if (isset($_POST['guardar_perfil'])) {
        $nom = trim($_POST['nom']);
        if ($nom !== '') {
            $stmt = $pdo->prepare("UPDATE usuaris SET nom = ? WHERE id = ?");
            $stmt->execute([$nom, $candidat_id]);
            $_SESSION['nom'] = $nom;
            $missatge = "Dades personals actualitzades.";
        }

        // Pujada de foto de perfil (JPG, PNG, WEBP)
        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                if (!is_dir('uploads/fotos'))
                    mkdir('uploads/fotos', 0777, true);

                // Esborrar foto anterior si existia
                $stmtOld = $pdo->prepare("SELECT foto_perfil FROM usuaris WHERE id = ?");
                $stmtOld->execute([$candidat_id]);
                $oldFoto = $stmtOld->fetchColumn();
                if ($oldFoto && file_exists($oldFoto))
                    unlink($oldFoto);

                $nom_foto = 'perfil_' . $candidat_id . '_' . time() . '.' . $ext;
                $ruta_foto = 'uploads/fotos/' . $nom_foto;

                if (move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_foto)) {
                    $stmt = $pdo->prepare("UPDATE usuaris SET foto_perfil = ? WHERE id = ?");
                    $stmt->execute([$ruta_foto, $candidat_id]);
                    $missatge = "Perfil i foto actualitzats correctament.";
                }
            } else {
                $missatge = "La foto ha de ser en format JPG, PNG o WEBP.";
                $tipus_msg = 'error';
            }
        }
    }

    // 2. AFEGIR EXPERIÈNCIA LABORAL
    if (isset($_POST['afegir_experiencia'])) {
        $carrec = trim($_POST['carrec']);
        $empresa = trim($_POST['empresa']);
        $data_inici = $_POST['data_inici'];
        $actualment = isset($_POST['actualment']) ? 1 : 0;
        $data_fi = ($actualment === 1 || empty($_POST['data_fi'])) ? null : $_POST['data_fi'];
        $funcions = trim($_POST['funcions']);

        if (comptarParaules($funcions) > 500) {
            $missatge = "La descripció de funcions no pot superar les 500 paraules.";
            $tipus_msg = 'error';
        } elseif ($actualment === 0 && empty($data_fi)) {
            $missatge = "Indica una data de finalització o marca que encara hi treballes.";
            $tipus_msg = 'error';
        } else {
            $stmt = $pdo->prepare("
                INSERT INTO experiencies (candidat_id, carrec, empresa, data_inici, data_fi, actualment, funcions) 
                VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$candidat_id, $carrec, $empresa, $data_inici, $data_fi, $actualment, $funcions]);
            $missatge = "Experiència laboral afegida!";
        }
    }

    // 3. ELIMINAR EXPERIÈNCIA
    if (isset($_POST['eliminar_exp'])) {
        $exp_id = (int) $_POST['exp_id'];
        $stmt = $pdo->prepare("DELETE FROM experiencies WHERE id = ? AND candidat_id = ?");
        $stmt->execute([$exp_id, $candidat_id]);
        $missatge = "Experiència eliminada.";
    }

    // 4. CANVIAR CONTRASENYA
    if (isset($_POST['canviar_password'])) {
        $pass_actual = $_POST['pass_actual'];
        $pass_nova = $_POST['pass_nova'];
        $pass_confirm = $_POST['pass_confirm'];

        $stmt = $pdo->prepare("SELECT password FROM usuaris WHERE id = ?");
        $stmt->execute([$candidat_id]);
        $hash_actual = $stmt->fetchColumn();

        if (!password_verify($pass_actual, $hash_actual)) {
            $missatge = "La contrasenya actual no és correcta.";
            $tipus_msg = 'error';
        } elseif ($pass_nova !== $pass_confirm) {
            $missatge = "Les contrasenyes noves no coincideixen.";
            $tipus_msg = 'error';
        } elseif (strlen($pass_nova) < 6) {
            $missatge = "La nova contrasenya ha de tenir almenys 6 caràcters.";
            $tipus_msg = 'error';
        } else {
            $nou_hash = password_hash($pass_nova, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("UPDATE usuaris SET password = ? WHERE id = ?");
            $stmt->execute([$nou_hash, $candidat_id]);
            $missatge = "Contrasenya actualitzada correctament!";
        }
    }
}

// OBTENIR DADES ACTUALS DEL CANDIDAT I EXPERIÈNCIES
$stmt = $pdo->prepare("SELECT nom, email, foto_perfil FROM usuaris WHERE id = ?");
$stmt->execute([$candidat_id]);
$usuari = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM experiencies WHERE candidat_id = ? ORDER BY actualment DESC, data_inici DESC");
$stmt->execute([$candidat_id]);
$experiencies = $stmt->fetchAll(PDO::FETCH_ASSOC);

// PAGINACIÓ DE LES MEVES CANDIDATURES (5 per pàgina)
$per_pagina = 5;
$pagina_actual = isset($_GET['pag']) && is_numeric($_GET['pag']) ? max(1, (int) $_GET['pag']) : 1;
$offset = ($pagina_actual - 1) * $per_pagina;

$stmtTotal = $pdo->prepare("SELECT COUNT(*) FROM candidatures WHERE candidat_id = ?");
$stmtTotal->execute([$candidat_id]);
$total_candidatures = (int) $stmtTotal->fetchColumn();
$total_pagines = ceil($total_candidatures / $per_pagina);

$stmtHist = $pdo->prepare("
    SELECT c.data_inscripcio, c.cv_ruta, o.id AS oferta_id, o.titol, o.ubicacio, u.nom AS empresa_nom
    FROM candidatures c
    JOIN ofertes o ON c.oferta_id = o.id
    JOIN usuaris u ON o.empresa_id = u.id
    WHERE c.candidat_id = :cid
    ORDER BY c.data_inscripcio DESC
    LIMIT :limit OFFSET :offset
");
$stmtHist->bindValue(':cid', $candidat_id, PDO::PARAM_INT);
$stmtHist->bindValue(':limit', $per_pagina, PDO::PARAM_INT);
$stmtHist->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmtHist->execute();
$historial = $stmtHist->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>El meu Perfil - Borsa de Treball</title>
    <link rel="stylesheet" href="style.css">
</head>

<body>

    <header>
        <div class="container">
            <a href="index.php" class="logo">BorsaTreball.</a>
            <nav>
                <a href="index.php">Ofertes</a>
                <a href="perfil.php" class="nav-profile" style="color: #fff; font-weight: 600;">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"
                        stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path>
                        <circle cx="12" cy="7" r="4"></circle>
                    </svg>
                    El meu perfil
                </a>
                <?php include 'notificacions_widget.php'; ?>
                <a href="logout.php">Sortir</a>
            </nav>
        </div>
    </header>

    <div class="container">
        <h1>El meu Perfil</h1>
        <p class="subtitle">Aquesta informació serà visible per a les empreses on t'inscriguis.</p>

        <?php if ($missatge): ?>
            <div class="alert"
                style="<?= $tipus_msg === 'error' ? 'border-left-color: #dc2626; background: #fef2f2; color: #991b1b;' : '' ?>">
                <?= htmlspecialchars($missatge) ?>
            </div>
        <?php endif; ?>

        <!-- BLOC 1: DADES PERSONALS I FOTO -->
        <div class="card">
            <div class="profile-header" style="margin-bottom: 20px;">
                <?php if (!empty($usuari['foto_perfil']) && file_exists($usuari['foto_perfil'])): ?>
                    <img src="<?= htmlspecialchars($usuari['foto_perfil']) ?>" alt="Foto de perfil" class="avatar-large">
                <?php else: ?>
                    <div class="avatar-large"><?= strtoupper(substr($usuari['nom'], 0, 1)) ?></div>
                <?php endif; ?>
                <div>
                    <h2 style="margin-bottom: 2px;"><?= htmlspecialchars($usuari['nom']) ?></h2>
                    <p class="subtitle" style="margin-bottom: 0;"><?= htmlspecialchars($usuari['email']) ?></p>
                </div>
            </div>

            <form method="POST" enctype="multipart/form-data">
                <label style="font-size: 0.88rem; color: var(--muted); display: block; margin-bottom: 4px;">Nom i
                    cognoms</label>
                <input type="text" name="nom" value="<?= htmlspecialchars($usuari['nom']) ?>" required>

                <label style="font-size: 0.88rem; color: var(--muted); display: block; margin-bottom: 4px;">Canviar foto
                    de perfil (JPG, PNG)</label>
                <input type="file" name="foto" accept="image/jpeg,image/png,image/webp">

                <button type="submit" name="guardar_perfil">Guardar dades</button>
            </form>
        </div>

        <!-- BLOC 2: EXPERIÈNCIA LABORAL -->
        <div class="card">
            <h2>Experiència Laboral</h2>
            <p class="subtitle">Afegeix els teus llocs de treball anteriors o actuals.</p>

            <!-- Llistat d'experiències guardades -->
            <?php if (!empty($experiencies)): ?>
                <div style="margin-bottom: 28px;">
                    <?php foreach ($experiencies as $exp): ?>
                        <div class="exp-item">
                            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                                <div>
                                    <h3 style="margin-bottom: 2px;"><?= htmlspecialchars($exp['carrec']) ?></h3>
                                    <p style="font-weight: 500; font-size: 0.95rem;"><?= htmlspecialchars($exp['empresa']) ?>
                                    </p>
                                    <p class="subtitle" style="margin-bottom: 8px; font-size: 0.85rem;">
                                        <?= date('m/Y', strtotime($exp['data_inici'])) ?> —
                                        <?= $exp['actualment'] ? 'Actualment' : date('m/Y', strtotime($exp['data_fi'])) ?>
                                    </p>
                                </div>
                                <form method="POST" onsubmit="return confirm('Eliminar aquesta experiència?');">
                                    <input type="hidden" name="exp_id" value="<?= $exp['id'] ?>">
                                    <button type="submit" name="eliminar_exp" class="btn-outline"
                                        style="padding: 4px 10px; font-size: 0.8rem; color: #dc2626;">Eliminar</button>
                                </form>
                            </div>
                            <p style="font-size: 0.92rem; white-space: pre-line;"><?= htmlspecialchars($exp['funcions']) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <!-- Formulari per afegir nova experiència -->
            <div style="border-top: 1px solid var(--border); padding-top: 20px;">
                <h3>+ Afegir experiència</h3>
                <form method="POST">
                    <div class="grid-2" style="gap: 12px; margin-bottom: 0;">
                        <input type="text" name="carrec" placeholder="Càrrec / Lloc (ex: Administratiu/va) *" required>
                        <input type="text" name="empresa" placeholder="Nom de l'empresa *" required>
                    </div>

                    <div class="grid-2" style="gap: 12px; margin-bottom: 0;">
                        <div>
                            <label
                                style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">Data
                                d'inici *</label>
                            <input type="date" name="data_inici" required>
                        </div>
                        <div id="grup-data-fi">
                            <label
                                style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">Data
                                de finalització</label>
                            <input type="date" name="data_fi" id="input-data-fi">
                        </div>
                    </div>

                    <label
                        style="display: flex; align-items: center; gap: 8px; margin-bottom: 15px; font-size: 0.92rem; cursor: pointer;">
                        <input type="checkbox" name="actualment" id="check-actualment"
                            style="width: auto; margin-bottom: 0;" onchange="toggleDataFi()">
                        Encara treballo en aquesta empresa
                    </label>

                    <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">
                        Funcions realitzades (màxim 500 paraules) *
                    </label>
                    <textarea name="funcions" id="textarea-funcions" rows="4"
                        placeholder="Explica les teves tasques principals..." required
                        oninput="comptarParaulesUI()"></textarea>
                    <span id="comptador-paraules"
                        style="display: block; font-size: 0.82rem; color: var(--muted); margin-top: -10px; margin-bottom: 15px;">
                        0 / 500 paraules
                    </span>

                    <button type="submit" name="afegir_experiencia" id="btn-afegir-exp">Afegir experiència</button>
                </form>
            </div>
        </div>

        <!-- BLOC 3: CANVIAR CONTRASENYA -->
        <div class="card">
            <h2>Seguretat i Contrasenya</h2>
            <form method="POST">
                <input type="password" name="pass_actual" placeholder="Contrasenya actual *" required>
                <div class="grid-2" style="gap: 12px; margin-bottom: 0;">
                    <input type="password" name="pass_nova" placeholder="Nova contrasenya (mín. 6 caràcters) *"
                        minlength="6" required>
                    <input type="password" name="pass_confirm" placeholder="Repeteix la nova contrasenya *"
                        minlength="6" required>
                </div>
                <button type="submit" name="canviar_password" class="btn-outline">Actualitzar contrasenya</button>
            </form>
        </div>
    </div>

    <script>
        function toggleDataFi() {
            const check = document.getElementById('check-actualment');
            const inputFi = document.getElementById('input-data-fi');
            const grupFi = document.getElementById('grup-data-fi');

            if (check.checked) {
                inputFi.value = '';
                inputFi.disabled = true;
                grupFi.style.opacity = '0.4';
            } else {
                inputFi.disabled = false;
                grupFi.style.opacity = '1';
            }
        }

        function comptarParaulesUI() {
            const text = document.getElementById('textarea-funcions').value.trim();
            const paraules = text === '' ? 0 : text.split(/\s+/).length;
            const comptador = document.getElementById('comptador-paraules');
            const btn = document.getElementById('btn-afegir-exp');

            comptador.textContent = paraules + ' / 500 paraules';
            if (paraules > 500) {
                comptador.style.color = '#dc2626';
                btn.disabled = true;
            } else {
                comptador.style.color = 'var(--muted)';
                btn.disabled = false;
            }
        }
    </script>

</body>

</html>