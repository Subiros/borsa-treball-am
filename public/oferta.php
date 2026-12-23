<?php
require __DIR__ . '/../config.php';

if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    header("Location: index.php");
    exit;
}

$oferta_id = (int) $_GET['id'];
$missatge = '';

// Obtenir dades de l'oferta
$stmt = $pdo->prepare("
    SELECT o.*, u.nom AS empresa_nom, u.verificada AS empresa_verificada
    FROM ofertes o
    JOIN usuaris u ON o.empresa_id = u.id
    WHERE o.id = ?
");
$stmt->execute([$oferta_id]);
$oferta = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$oferta) {
    header("Location: index.php");
    exit;
}

// Comprovar permisos de visibilitat si l'oferta encara no està validada
$es_pendent = (isset($oferta['validada']) && (int) $oferta['validada'] === 0);
if ($es_pendent) {
    $es_admin = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin');
    $es_propietaria = (isset($_SESSION['usuari_id']) && (int) $_SESSION['usuari_id'] === (int) $oferta['empresa_id']);

    if (!$es_admin && !$es_propietaria) {
        header("Location: index.php");
        exit;
    }
}

$preguntes = !empty($oferta['preguntes']) ? json_decode($oferta['preguntes'], true) : [];
if (!is_array($preguntes)) {
    $preguntes = [];
}

$avui = date('Y-m-d');
$tancada_manual = (($oferta['estat'] ?? 'oberta') === 'tancada');
$tancada = $tancada_manual || (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);

// Carregar documents desats del candidat si ha iniciat sessió
$docs_perfil = [];
if (isset($_SESSION['usuari_id']) && $_SESSION['rol'] === 'candidat') {
    $stmtDocs = $pdo->prepare("SELECT id, titol, ruta FROM candidat_documents WHERE candidat_id = ? ORDER BY creat_el DESC");
    $stmtDocs->execute([$_SESSION['usuari_id']]);
    $docs_perfil = $stmtDocs->fetchAll(PDO::FETCH_ASSOC);
}

// Processar inscripció del candidat
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscriure'])) {
    if ($es_pendent) {
        $missatge = "Aquesta oferta encara està pendent de validació per l'administrador.";
    } elseif ($tancada) {
        $missatge = "El procés de selecció d'aquesta oferta ha finalitzat.";
    } elseif (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
        $missatge = "Has d'iniciar sessió com a candidat per inscriure't.";
    } else {
        $candidat_id = (int) $_SESSION['usuari_id'];

        $respostes_arr = [];
        $ruta_primer_doc = null;
        $error_validacio = '';

        $arrel_projecte = file_exists(__DIR__ . '/uploads') ? __DIR__ : dirname(__DIR__);
        $carpeta_fisica = defined('RUTA_UPLOADS_FISICA') ? RUTA_UPLOADS_FISICA : $arrel_projecte . '/uploads/';
        $carpeta_web = defined('RUTA_UPLOADS_WEB') ? RUTA_UPLOADS_WEB : '/uploads/';

        foreach ($preguntes as $idx => $p) {
            $tipus = $p['tipus'] ?? 'text';
            $text_pregunta = $p['text'] ?? '';

            if ($tipus === 'file') {
                $origen_doc = $_POST['origen_doc'][$idx] ?? 'dispositiu';
                $ruta_doc_web = '';

                // Opció A: Document desat al perfil
                if ($origen_doc === 'perfil') {
                    $doc_id = (int) ($_POST['doc_perfil_id'][$idx] ?? 0);
                    $stmtDocSel = $pdo->prepare("SELECT ruta FROM candidat_documents WHERE id = ? AND candidat_id = ?");
                    $stmtDocSel->execute([$doc_id, $candidat_id]);
                    $ruta_trobada = $stmtDocSel->fetchColumn();

                    if ($ruta_trobada) {
                        $ruta_doc_web = $ruta_trobada;
                    } else {
                        $error_validacio = "Selecciona un document vàlid del teu perfil per a: «" . $text_pregunta . "».";
                        break;
                    }
                }
                // Opció B: Pujar un PDF nou des del dispositiu
                else {
                    if (isset($_FILES['respostes_file']['error'][$idx]) && $_FILES['respostes_file']['error'][$idx] === UPLOAD_ERR_OK) {
                        $nom_original = $_FILES['respostes_file']['name'][$idx];
                        $tmp_name = $_FILES['respostes_file']['tmp_name'][$idx];
                        $ext = strtolower(pathinfo($nom_original, PATHINFO_EXTENSION));

                        if ($ext === 'pdf') {
                            if (!is_dir($carpeta_fisica)) {
                                mkdir($carpeta_fisica, 0755, true);
                            }

                            $nom_arxiu = 'doc_' . $candidat_id . '_' . $oferta_id . '_' . $idx . '_' . time() . '.pdf';
                            $ruta_fisica = $carpeta_fisica . $nom_arxiu;
                            $ruta_web = $carpeta_web . $nom_arxiu;

                            if (move_uploaded_file($tmp_name, $ruta_fisica)) {
                                $ruta_doc_web = $ruta_web;

                                if (isset($_POST['desar_al_perfil'][$idx])) {
                                    $titol_nou = pathinfo($nom_original, PATHINFO_FILENAME);
                                    $pdo->prepare("INSERT INTO candidat_documents (candidat_id, titol, ruta) VALUES (?, ?, ?)")
                                        ->execute([$candidat_id, $titol_nou, $ruta_web]);
                                }
                            } else {
                                $error_validacio = "Error al guardar el document a la carpeta uploads.";
                                break;
                            }
                        } else {
                            $error_validacio = "El document de «" . $text_pregunta . "» ha de ser obligatòriament en format PDF.";
                            break;
                        }
                    } else {
                        $error_validacio = "Si us plau, adjunta el document PDF requerit a: «" . $text_pregunta . "».";
                        break;
                    }
                }

                if ($ruta_primer_doc === null && $ruta_doc_web !== '') {
                    $ruta_primer_doc = $ruta_doc_web;
                }

                $respostes_arr[] = [
                    'pregunta' => $text_pregunta,
                    'tipus' => 'file',
                    'resposta' => $ruta_doc_web
                ];
            } else {
                $resp = trim($_POST['respostes'][$idx] ?? '');
                if ($resp === '') {
                    $error_validacio = "Si us plau, respon totes les preguntes de l'oferta.";
                    break;
                }
                $respostes_arr[] = [
                    'pregunta' => $text_pregunta,
                    'tipus' => $tipus,
                    'resposta' => $resp
                ];
            }
        }

        if ($error_validacio !== '') {
            $missatge = $error_validacio;
        } else {
            $respostes_json = !empty($respostes_arr) ? json_encode($respostes_arr, JSON_UNESCAPED_UNICODE) : null;

            try {
                $stmt = $pdo->prepare("INSERT INTO candidatures (oferta_id, candidat_id, cv_ruta, respostes) VALUES (?, ?, ?, ?)");
                $stmt->execute([$oferta_id, $candidat_id, $ruta_primer_doc, $respostes_json]);

                $nom_candidat = $_SESSION['nom'];
                $titol_notif = "Nova candidatura: " . $oferta['titol'];
                $text_notif = $nom_candidat . " s'ha inscrit a la teva oferta.";
                $enllac_notif = "veure_perfil.php?id=" . $candidat_id;

                $stmtNotif = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)");
                $stmtNotif->execute([$oferta['empresa_id'], $titol_notif, $text_notif, $enllac_notif]);

                $missatge = "T'has inscrit correctament a l'oferta!";
            } catch (PDOException $e) {
                $missatge = "Ja estàs inscrit en aquesta oferta.";
            }
        }
    }
}

// Comptar inscrits actuals
$stmt = $pdo->prepare("SELECT COUNT(*) FROM candidatures WHERE oferta_id = ?");
$stmt->execute([$oferta_id]);
$total_inscrits = $stmt->fetchColumn();

// Comprovar si el candidat connectat ja hi està inscrit
$ja_inscrit = false;
if (isset($_SESSION['usuari_id']) && $_SESSION['rol'] === 'candidat') {
    $stmt = $pdo->prepare("SELECT id FROM candidatures WHERE oferta_id = ? AND candidat_id = ?");
    $stmt->execute([$oferta_id, $_SESSION['usuari_id']]);
    $ja_inscrit = (bool) $stmt->fetch();
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($oferta['titol']) ?> - Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="container">
        <?php if ($missatge): ?>
            <div class="alert"><?= htmlspecialchars($missatge) ?></div>
        <?php endif; ?>

        <?php if ($es_pendent): ?>
            <div class="alert" style="background: #fef3c7; color: #92400e; border-color: #fde68a;">
                ⏳ Aquesta oferta encara està <strong>pendent de validació</strong> per part d'un administrador i no és
                visible al públic.
            </div>
        <?php endif; ?>

        <div class="card">
            <?php
            $zona = new DateTimeZone('Europe/Madrid');
            $avui = new DateTimeImmutable('today', $zona);
            $tancada = false;
            $dies_restants = null;
            if (!empty($oferta['data_tancament'])) {
                $tancament = new DateTimeImmutable(
                    $oferta['data_tancament'],
                    $zona
                );
                $dies_restants = (int) $avui->diff($tancament)->format('%r%a');
                if ($dies_restants < 0) {
                    $tancada = true;
                }
            }
            ?>
            <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                <div>
                    <h1><?= htmlspecialchars($oferta['titol']) ?></h1>
                    <p class="subtitle" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong>
                            <a href="/zona_empresa/perfil_empresa.php?id=<?= (int)$oferta['empresa_id'] ?>"
                                onclick="event.stopPropagation();"
                                style="color: inherit; font-weight: 700; text-decoration: none;"
                                onmouseover="this.style.textDecoration='underline'"
                                onmouseout="this.style.textDecoration='none'">
                                <?= htmlspecialchars($oferta['empresa_nom']) ?>
                            </a>
                        </strong>
                        <?php if ($oferta['empresa_verificada'] == 1): ?>
                            <?php include __DIR__ . '/../includes/badge_verificada.php'; ?>
                        <?php endif; ?>
                    </p>
                </div>

                <?php if ($es_pendent): ?>
                    <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">
                        ⏳ Pendent de validar
                    </span>
                <?php elseif ($tancada): ?>
                    <span class="badge badge-closed-inside">
                        Inscripció tancada
                    </span>
                <?php elseif ($dies_restants !== null && $dies_restants <= 10): ?>
                    <span class="badge badge-dies-inside">
                        Aquesta oferta tanca en <?= $dies_restants ?> dies
                    </span>
                <?php else: ?>
                    <span class="badge badge-open-inside">
                        Oferta oberta
                    </span>
                <?php endif; ?>
            </div>

            <!-- Dades estructurades de l'oferta -->
            <div class="oferta-meta-grid">
                <div class="meta-item">
                    <strong>Ubicació</strong>
                    <span><?= htmlspecialchars($oferta['ubicacio']) ?></span>
                </div>
                <div class="meta-item">
                    <strong>Sou</strong>
                    <span><?= !empty($oferta['sou']) ? htmlspecialchars($oferta['sou']) : 'No especificat' ?></span>
                </div>
                <div class="meta-item">
                    <strong>Horari</strong>
                    <span><?= !empty($oferta['horari']) ? htmlspecialchars($oferta['horari']) : 'No especificat' ?></span>
                </div>
                <div class="meta-item">
                    <strong>Tancament inscripció</strong>
                    <span>
                        <?php if ($tancada_manual): ?>
                            Selecció tancada per l'empresa
                        <?php elseif (!empty($oferta['data_tancament'])): ?>
                            <?= date('d/m/Y', strtotime($oferta['data_tancament'])) ?>
                        <?php else: ?>
                            Sense data límit
                        <?php endif; ?>
                    </span>
                </div>
            </div>

            <!-- Descripció completa -->
            <h3 style="margin-top: 24px;">Descripció del lloc</h3>
            <div class="descripcio-formatada" style="margin-bottom: 28px; line-height: 1.65;">
                <?php
                $desc_neta = netejarHtmlOferta($oferta['descripcio']);
                echo ($desc_neta === strip_tags($desc_neta)) ? nl2br(htmlspecialchars($desc_neta)) : $desc_neta;
                ?>
            </div>

            <!-- Bloc d'inscripció -->
            <div style="border-top: 1px solid var(--border); padding-top: 20px;">
                <?php if ($tancada): ?>
                    <p style="color: #991b1b; font-weight: 500;">
                        🔒 Aquesta oferta ja no admet noves candidatures
                        <?= (!$tancada_manual && !empty($oferta['data_tancament'])) ? '(termini finalitzat el ' . date('d/m/Y', strtotime($oferta['data_tancament'])) . ')' : '(procés de selecció tancat per l\'empresa)' ?>.
                    </p>
                <?php elseif (!isset($_SESSION['usuari_id'])): ?>
                    <p class="subtitle">Vols optar a aquest lloc de treball?</p>
                    <a href="auth.php" class="btn">Inicia sessió o registra't per inscriure't</a>
                <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                    <?php if ($ja_inscrit): ?>
                        <p style="color: #166534; font-weight: 600;">✓ Ja t'has inscrit correctament en aquesta oferta.</p>
                    <?php else: ?>
                        <h3>Inscriu-te a aquesta oferta</h3>
                        <form method="POST" enctype="multipart/form-data" style="margin-top: 12px;">

                            <!-- Preguntes de l'empresa (incloent documents PDF si s'han afegit com a pregunta) -->
                            <?php if (!empty($preguntes)): ?>
                                <?php foreach ($preguntes as $idx => $p): ?>
                                    <?php $tipus_p = $p['tipus'] ?? 'text'; ?>

                                    <?php if ($tipus_p === 'file'): ?>
                                        <div style="margin-bottom: 18px; padding: 14px; background: #f8fafc; border: 1px solid var(--border); border-radius: 8px;">
                                            <label style="font-size: 0.92rem; font-weight: 600; display: block; margin-bottom: 8px;">
                                                <?= htmlspecialchars($p['text']) ?> (PDF) *
                                            </label>

                                            <?php if (!empty($docs_perfil)): ?>
                                                <div style="display: flex; gap: 16px; flex-wrap: wrap; margin-bottom: 12px;">
                                                    <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 0.9rem;">
                                                        <input type="radio" name="origen_doc[<?= $idx ?>]" value="perfil" checked style="width: auto; margin: 0;"
                                                            onchange="canviarOrigenDoc(<?= $idx ?>)">
                                                        Arxius desats al meu perfil
                                                    </label>
                                                    <label style="display: flex; align-items: center; gap: 6px; cursor: pointer; font-size: 0.9rem;">
                                                        <input type="radio" name="origen_doc[<?= $idx ?>]" value="dispositiu" style="width: auto; margin: 0;"
                                                            onchange="canviarOrigenDoc(<?= $idx ?>)">
                                                        Pujar des del dispositiu
                                                    </label>
                                                </div>

                                                <div id="bloc-doc-perfil-<?= $idx ?>">
                                                    <select name="doc_perfil_id[<?= $idx ?>]" id="select-doc-perfil-<?= $idx ?>" style="margin-bottom: 0;">
                                                        <?php foreach ($docs_perfil as $d): ?>
                                                            <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['titol']) ?>.pdf</option>
                                                        <?php endforeach; ?>
                                                    </select>
                                                </div>

                                                <div id="bloc-doc-dispositiu-<?= $idx ?>" style="display: none;">
                                                    <input type="file" name="respostes_file[<?= $idx ?>]" id="input-doc-file-<?= $idx ?>" accept=".pdf">
                                                    <label style="display: flex; align-items: center; gap: 8px; font-size: 0.86rem; color: var(--muted); cursor: pointer;">
                                                        <input type="checkbox" name="desar_al_perfil[<?= $idx ?>]" value="1" style="width: auto; margin: 0;">
                                                        Desar aquest document també al meu perfil
                                                    </label>
                                                </div>
                                            <?php else: ?>
                                                <input type="hidden" name="origen_doc[<?= $idx ?>]" value="dispositiu">
                                                <input type="file" name="respostes_file[<?= $idx ?>]" accept=".pdf" required>
                                                <label style="display: flex; align-items: center; gap: 8px; font-size: 0.86rem; color: var(--muted); cursor: pointer;">
                                                    <input type="checkbox" name="desar_al_perfil[<?= $idx ?>]" value="1" style="width: auto; margin: 0;">
                                                    Desar aquest document al meu perfil per a properes ofertes
                                                </label>
                                            <?php endif; ?>
                                        </div>
                                    <?php else: ?>
                                        <label style="font-size: 0.92rem; font-weight: 500; display: block; margin-bottom: 6px;">
                                            <?= htmlspecialchars($p['text']) ?> *
                                        </label>
                                        <input type="<?= $tipus_p === 'number' ? 'number' : 'text' ?>" name="respostes[<?= $idx ?>]"
                                            placeholder="<?= $tipus_p === 'number' ? 'Introdueix un número' : 'La teva resposta' ?>"
                                            required>
                                    <?php endif; ?>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <button type="submit" name="inscriure">Enviar candidatura</button>
                        </form>

                        <script>
                            function canviarOrigenDoc(idx) {
                                const seleccionat = document.querySelector(`input[name="origen_doc[${idx}]"]:checked`);
                                if (!seleccionat) return;

                                const esPerfil = seleccionat.value === 'perfil';
                                const blocPerfil = document.getElementById(`bloc-doc-perfil-${idx}`);
                                const blocDisp = document.getElementById(`bloc-doc-dispositiu-${idx}`);
                                const selectPerfil = document.getElementById(`select-doc-perfil-${idx}`);
                                const inputFile = document.getElementById(`input-doc-file-${idx}`);

                                if (blocPerfil) blocPerfil.style.display = esPerfil ? 'block' : 'none';
                                if (blocDisp) blocDisp.style.display = esPerfil ? 'none' : 'block';
                                if (selectPerfil) selectPerfil.required = esPerfil;
                                if (inputFile) inputFile.required = !esPerfil;
                            }
                        </script>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="subtitle">Estàs navegant amb un compte de tipus
                        <strong><?= htmlspecialchars($_SESSION['rol']) ?></strong>. Només els candidats es poden inscriure a
                        les ofertes.
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>

</html>