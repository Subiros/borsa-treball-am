<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
    header("Location: auth.php");
    exit;
}

$candidat_id = (int) $_SESSION['usuari_id'];
$missatge = '';
$tipus_msg = 'info';

if (isset($_GET['msg'])) {
    if ($_GET['msg'] === 'exp_afegida') $missatge = "Experiència laboral afegida!";
    if ($_GET['msg'] === 'doc_pujat') $missatge = "Document desat correctament al teu perfil.";
}

function comptarParaules($text)
{
    $net = trim(preg_replace('/\s+/', ' ', $text));
    return $net === '' ? 0 : count(explode(' ', $net));
}

$carpeta_fisica = defined('RUTA_UPLOADS_FISICA') ? RUTA_UPLOADS_FISICA : dirname(__DIR__) . '/uploads/';
$carpeta_web    = defined('RUTA_UPLOADS_WEB') ? RUTA_UPLOADS_WEB : '/uploads/';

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

        if (isset($_FILES['foto']) && $_FILES['foto']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
                if (!is_dir($carpeta_fisica)) {
                    mkdir($carpeta_fisica, 0755, true);
                }

                $stmtOld = $pdo->prepare("SELECT foto_perfil FROM usuaris WHERE id = ?");
                $stmtOld->execute([$candidat_id]);
                $oldFoto = $stmtOld->fetchColumn();
                if (!empty($oldFoto)) {
                    $oldFotoFisica = dirname(__DIR__) . '/' . ltrim($oldFoto, '/');
                    if (file_exists($oldFotoFisica)) {
                        @unlink($oldFotoFisica);
                    }
                }

                $nom_foto    = 'perfil_' . $candidat_id . '_' . time() . '.' . $ext;
                $ruta_fisica = $carpeta_fisica . $nom_foto;
                $ruta_web    = $carpeta_web . $nom_foto;

                if (move_uploaded_file($_FILES['foto']['tmp_name'], $ruta_fisica)) {
                    $pdo->prepare("UPDATE usuaris SET foto_perfil = ? WHERE id = ?")
                        ->execute([$ruta_web, $candidat_id]);
                    $_SESSION['foto_perfil'] = $ruta_web;
                    $missatge = "Dades personals i foto de perfil actualitzades.";
                } else {
                    $missatge = "No s'ha pogut desar la imatge a la carpeta uploads.";
                    $tipus_msg = 'error';
                }
            } else {
                $missatge = "La foto ha de ser en format JPG, PNG o WEBP.";
                $tipus_msg = 'error';
            }
        }
    }

    // 2. AFEGIR EXPERIÈNCIA LABORAL (i recarregar automàticament la pàgina)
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

            header("Location: perfil.php?msg=exp_afegida");
            exit;
        }
    }

    // 3. ELIMINAR EXPERIÈNCIA
    if (isset($_POST['eliminar_exp'])) {
        $exp_id = (int) $_POST['exp_id'];
        $stmt = $pdo->prepare("DELETE FROM experiencies WHERE id = ? AND candidat_id = ?");
        $stmt->execute([$exp_id, $candidat_id]);
        $missatge = "Experiència eliminada.";
    }

    // 4. DESAR UN DOCUMENT / CV AL PERFIL (PDF)
    if (isset($_POST['pujar_document'])) {
        $titol_doc = trim($_POST['titol_doc'] ?? '');
        if ($titol_doc === '' && isset($_FILES['arxiu_doc']['name'])) {
            $titol_doc = pathinfo($_FILES['arxiu_doc']['name'], PATHINFO_FILENAME);
        }

        if (isset($_FILES['arxiu_doc']) && $_FILES['arxiu_doc']['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo($_FILES['arxiu_doc']['name'], PATHINFO_EXTENSION));
            if ($ext === 'pdf') {
                if (!is_dir($carpeta_fisica)) {
                    mkdir($carpeta_fisica, 0755, true);
                }

                $nom_doc     = 'doc_' . $candidat_id . '_' . time() . '_' . mt_rand(100, 999) . '.pdf';
                $ruta_fisica = $carpeta_fisica . $nom_doc;
                $ruta_web    = $carpeta_web . $nom_doc;

                if (move_uploaded_file($_FILES['arxiu_doc']['tmp_name'], $ruta_fisica)) {
                    $stmtDoc = $pdo->prepare("INSERT INTO candidat_documents (candidat_id, titol, ruta) VALUES (?, ?, ?)");
                    $stmtDoc->execute([$candidat_id, $titol_doc, $ruta_web]);

                    header("Location: perfil.php?msg=doc_pujat");
                    exit;
                } else {
                    $missatge = "Error al guardar el PDF a la carpeta uploads.";
                    $tipus_msg = 'error';
                }
            } else {
                $missatge = "Només es permeten arxius en format PDF.";
                $tipus_msg = 'error';
            }
        } else {
            $missatge = "Selecciona un arxiu PDF vàlid.";
            $tipus_msg = 'error';
        }
    }

    // 5. ELIMINAR DOCUMENT DESAT
    if (isset($_POST['eliminar_doc'])) {
        $doc_id = (int) $_POST['doc_id'];
        $stmtGetDoc = $pdo->prepare("SELECT ruta FROM candidat_documents WHERE id = ? AND candidat_id = ?");
        $stmtGetDoc->execute([$doc_id, $candidat_id]);
        $ruta_esborrar = $stmtGetDoc->fetchColumn();

        if ($ruta_esborrar) {
            // Comprovar que no s'estigui usant en cap candidatura abans d'esborrar-lo del disc
            $stmtEnUs = $pdo->prepare("SELECT COUNT(*) FROM candidatures WHERE cv_ruta = ?");
            $stmtEnUs->execute([$ruta_esborrar]);
            if ((int)$stmtEnUs->fetchColumn() === 0) {
                $fitxer_fisic = dirname(__DIR__) . '/' . ltrim($ruta_esborrar, '/');
                if (file_exists($fitxer_fisic)) {
                    @unlink($fitxer_fisic);
                }
            }

            $pdo->prepare("DELETE FROM candidat_documents WHERE id = ? AND candidat_id = ?")
                ->execute([$doc_id, $candidat_id]);
            $missatge = "Document eliminat del teu perfil.";
        }
    }

    // 6. CANVIAR CONTRASENYA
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

// OBTENIR DADES ACTUALS DEL CANDIDAT, EXPERIÈNCIES I DOCUMENTS DESATS
$stmt = $pdo->prepare("SELECT nom, email, foto_perfil FROM usuaris WHERE id = ?");
$stmt->execute([$candidat_id]);
$usuari = $stmt->fetch(PDO::FETCH_ASSOC);

$stmt = $pdo->prepare("SELECT * FROM experiencies WHERE candidat_id = ? ORDER BY actualment DESC, data_inici DESC");
$stmt->execute([$candidat_id]);
$experiencies = $stmt->fetchAll(PDO::FETCH_ASSOC);

$stmtDocs = $pdo->prepare("SELECT * FROM candidat_documents WHERE candidat_id = ? ORDER BY creat_el DESC");
$stmtDocs->execute([$candidat_id]);
$documents_desats = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>El meu Perfil - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .modal-backdrop {
            position: fixed;
            inset: 0;
            background: rgba(15, 23, 42, 0.55);
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
            z-index: 1000;
        }
        .modal-backdrop.open {
            display: flex;
        }
        .modal-box {
            background: #ffffff;
            border-radius: 12px;
            width: 100%;
            max-width: 580px;
            max-height: 90vh;
            overflow-y: auto;
            padding: 24px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.25);
        }
        .modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 14px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border);
        }
        .modal-close {
            background: transparent;
            border: none;
            font-size: 1.4rem;
            line-height: 1;
            color: var(--muted);
            cursor: pointer;
            padding: 4px 8px;
            width: auto;
        }
        .doc-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            padding: 12px;
            border: 1px solid var(--border);
            border-radius: 8px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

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
                <?php if (!empty($usuari['foto_perfil']) && file_exists(dirname(__DIR__) . '/' . ltrim($usuari['foto_perfil'], '/'))): ?>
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
                    de perfil (JPG, PNG, WEBP)</label>
                <input type="file" name="foto" accept="image/jpeg,image/png,image/webp">

                <button type="submit" name="guardar_perfil">Guardar dades</button>
            </form>
        </div>

        <!-- BLOC 2: EXPERIÈNCIA LABORAL I GENERADOR DE CV -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <div>
                    <h2 style="margin-bottom: 2px;">Experiència Laboral</h2>
                    <p class="subtitle" style="margin-bottom: 0;">Afegeix els teus llocs de treball i genera el teu CV automàticament.</p>
                </div>
                <div style="display: flex; gap: 8px; flex-wrap: wrap;">
                    <button type="button" class="btn btn-outline" style="width: auto;" onclick="obrirModal('modalGenerarCV')">
                        📄 Generar CV
                    </button>
                    <button type="button" class="btn" style="width: auto;" onclick="obrirModal('modalExperiencia')">
                        + Afegir experiència
                    </button>
                </div>
            </div>

            <?php if (empty($experiencies)): ?>
                <p class="subtitle" style="margin-bottom: 0;">Encara no has afegit cap experiència laboral.</p>
            <?php else: ?>
                <div>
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
        </div>

        <!-- BLOC 3: ARXIUS I CURRÍCULUMS DESATS AL PERFIL -->
        <div class="card">
            <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px;">
                <div>
                    <h2 style="margin-bottom: 2px;">Els meus Currículums i Documents (PDF)</h2>
                    <p class="subtitle" style="margin-bottom: 0;">Desa aquí els teus CVs per seleccionar-los ràpidament quan t'inscriguis a una oferta.</p>
                </div>
                <button type="button" class="btn btn-outline" style="width: auto;" onclick="obrirModal('modalPujarDoc')">
                    + Pujar nou PDF
                </button>
            </div>

            <?php if (empty($documents_desats)): ?>
                <p class="subtitle" style="margin-bottom: 0;">No tens cap PDF desat al perfil.</p>
            <?php else: ?>
                <div>
                    <?php foreach ($documents_desats as $doc): ?>
                        <div class="doc-row">
                            <div>
                                <strong><?= htmlspecialchars($doc['titol']) ?></strong>
                                <div style="font-size: 0.82rem; color: var(--muted);">
                                    Desat el <?= date('d/m/Y', strtotime($doc['creat_el'])) ?>
                                </div>
                            </div>
                            <div style="display: flex; gap: 8px; align-items: center;">
                                <a href="<?= htmlspecialchars($doc['ruta']) ?>" target="_blank" class="btn btn-outline" style="padding: 5px 12px; font-size: 0.84rem;">Veure PDF</a>
                                <form method="POST" style="margin: 0;" onsubmit="return confirm('Segur que vols eliminar aquest document?');">
                                    <input type="hidden" name="doc_id" value="<?= $doc['id'] ?>">
                                    <button type="submit" name="eliminar_doc" class="btn-outline" style="padding: 5px 10px; font-size: 0.84rem; color: #dc2626;">Eliminar</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <!-- BLOC 4: CANVIAR CONTRASENYA -->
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

    <!-- =========================================================
         POP-UP 1: AFEGIR EXPERIÈNCIA LABORAL
         ========================================================= -->
    <div class="modal-backdrop" id="modalExperiencia" onclick="tancarSiFora(event, 'modalExperiencia')">
        <div class="modal-box">
            <div class="modal-header">
                <h3 style="margin: 0;">+ Afegir experiència laboral</h3>
                <button type="button" class="modal-close" onclick="tancarModal('modalExperiencia')">×</button>
            </div>
            <form method="POST">
                <div class="grid-2" style="gap: 12px; margin-bottom: 0;">
                    <input type="text" name="carrec" placeholder="Càrrec / Lloc (ex: Administratiu/va) *" required>
                    <input type="text" name="empresa" placeholder="Nom de l'empresa *" required>
                </div>

                <div class="grid-2" style="gap: 12px; margin-bottom: 0;">
                    <div>
                        <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">Data d'inici *</label>
                        <input type="date" name="data_inici" required>
                    </div>
                    <div id="grup-data-fi">
                        <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">Data de finalització</label>
                        <input type="date" name="data_fi" id="input-data-fi">
                    </div>
                </div>

                <label style="display: flex; align-items: center; gap: 8px; margin-bottom: 15px; font-size: 0.92rem; cursor: pointer;">
                    <input type="checkbox" name="actualment" id="check-actualment" style="width: auto; margin-bottom: 0;" onchange="toggleDataFi()">
                    Encara treballo en aquesta empresa
                </label>

                <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">
                    Funcions realitzades (màxim 500 paraules) *
                </label>
                <textarea name="funcions" id="textarea-funcions" rows="4"
                    placeholder="Explica les teves tasques principals..." required oninput="comptarParaulesUI()"></textarea>
                <span id="comptador-paraules"
                    style="display: block; font-size: 0.82rem; color: var(--muted); margin-top: -10px; margin-bottom: 15px;">
                    0 / 500 paraules
                </span>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline" style="width: auto;" onclick="tancarModal('modalExperiencia')">Cancel·lar</button>
                    <button type="submit" name="afegir_experiencia" id="btn-afegir-exp" style="width: auto;">Guardar experiència</button>
                </div>
            </form>
        </div>
    </div>

    <!-- =========================================================
         POP-UP 2: GENERAR CV DES DE L'EXPERIÈNCIA
         ========================================================= -->
    <div class="modal-backdrop" id="modalGenerarCV" onclick="tancarSiFora(event, 'modalGenerarCV')">
        <div class="modal-box">
            <div class="modal-header">
                <h3 style="margin: 0;">Generar CV amb la meva experiència</h3>
                <button type="button" class="modal-close" onclick="tancarModal('modalGenerarCV')">×</button>
            </div>
            <form method="GET" action="/zona_candidat/generar_cv">
                <p class="subtitle" style="font-size: 0.9rem;">
                    Es creará un currículum formatat amb les teves dades personals, la teva foto i les <strong><?= count($experiencies) ?></strong> experiències afegides.
                </p>
                <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">
                    Breu presentació o objectiu professional (opcional)
                </label>
                <textarea name="resum" rows="3" placeholder="Ex: Professional amb experiència en atenció al client i gestió administrativa..."></textarea>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline" style="width: auto;" onclick="tancarModal('modalGenerarCV')">Cancel·lar</button>
                    <button type="submit" style="width: auto;">Veure i descarregar CV</button>
                </div>
            </form>
        </div>
    </div>

    <!-- =========================================================
         POP-UP 3: PUJAR DOCUMENT PDF AL PERFIL
         ========================================================= -->
    <div class="modal-backdrop" id="modalPujarDoc" onclick="tancarSiFora(event, 'modalPujarDoc')">
        <div class="modal-box">
            <div class="modal-header">
                <h3 style="margin: 0;">Desar nou CV / Document (PDF)</h3>
                <button type="button" class="modal-close" onclick="tancarModal('modalPujarDoc')">×</button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">
                    Nom identificatiu (ex: CV General 2026) *
                </label>
                <input type="text" name="titol_doc" placeholder="Nom del document *" required>

                <label style="font-size: 0.85rem; color: var(--muted); display: block; margin-bottom: 4px;">
                    Selecciona l'arxiu PDF *
                </label>
                <input type="file" name="arxiu_doc" accept=".pdf,application/pdf" required>

                <div style="display: flex; justify-content: flex-end; gap: 8px;">
                    <button type="button" class="btn btn-outline" style="width: auto;" onclick="tancarModal('modalPujarDoc')">Cancel·lar</button>
                    <button type="submit" name="pujar_document" style="width: auto;">Desar al perfil</button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function obrirModal(id) {
            const el = document.getElementById(id);
            if (el) el.classList.add('open');
        }

        function tancarModal(id) {
            const el = document.getElementById(id);
            if (el) el.classList.remove('open');
        }

        function tancarSiFora(e, id) {
            if (e.target.id === id) tancarModal(id);
        }

        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                document.querySelectorAll('.modal-backdrop.open').forEach(m => m.classList.remove('open'));
            }
        });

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