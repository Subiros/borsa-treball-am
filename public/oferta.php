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
$es_pendent = (isset($oferta['validada']) && (int)$oferta['validada'] === 0);
if ($es_pendent) {
    $es_admin = (isset($_SESSION['rol']) && $_SESSION['rol'] === 'admin');
    $es_propietaria = (isset($_SESSION['usuari_id']) && (int)$_SESSION['usuari_id'] === (int)$oferta['empresa_id']);

    if (!$es_admin && !$es_propietaria) {
        header("Location: index.php");
        exit;
    }
}

$preguntes = !empty($oferta['preguntes']) ? json_decode($oferta['preguntes'], true) : [];
$avui = date('Y-m-d');
$tancada = (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);

// Processar inscripció del candidat
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['inscriure'])) {
    if ($es_pendent) {
        $missatge = "Aquesta oferta encara està pendent de validació per l'administrador.";
    } elseif ($tancada) {
        $missatge = "El termini d'inscripció per a aquesta oferta ha finalitzat.";
    } elseif (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
        $missatge = "Has d'iniciar sessió com a candidat per inscriure't.";
    } else {
        $candidat_id = $_SESSION['usuari_id'];

        // Recollir i validar respostes a les preguntes
        $respostes_arr = [];
        $falten_respostes = false;
        foreach ($preguntes as $idx => $p) {
            $resp = trim($_POST['respostes'][$idx] ?? '');
            if ($resp === '') {
                $falten_respostes = true;
            }
            $respostes_arr[] = [
                'pregunta' => $p['text'],
                'resposta' => $resp
            ];
        }
        $respostes_json = !empty($respostes_arr) ? json_encode($respostes_arr, JSON_UNESCAPED_UNICODE) : null;

        if ($falten_respostes) {
            $missatge = "Si us plau, respon totes les preguntes de l'oferta.";
        } elseif (isset($_FILES['cv']) && $_FILES['cv']['error'] === 0) {
            $ext = strtolower(pathinfo($_FILES['cv']['name'], PATHINFO_EXTENSION));
            if ($ext === 'pdf') {
                $nom_arxiu = 'cv_' . $candidat_id . '_' . $oferta_id . '_' . time() . '.pdf';
                $ruta_fisica = RUTA_UPLOADS_FISICA . $nom_arxiu;
                $ruta_web = RUTA_UPLOADS_WEB . $nom_arxiu;

                if (!is_dir(RUTA_UPLOADS_FISICA)) {
                    mkdir(RUTA_UPLOADS_FISICA, 0755, true);
                }

                if (move_uploaded_file($_FILES['cv']['tmp_name'], $ruta_fisica)) {
                    try {
                        $stmt = $pdo->prepare("INSERT INTO candidatures (oferta_id, candidat_id, cv_ruta, respostes) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$oferta_id, $candidat_id, $ruta_web, $respostes_json]);
                        
                        // Crear notificació per a l'empresa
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
                } else {
                    $missatge = "Error al guardar l'arxiu. Comprova que la carpeta 'uploads' existeix.";
                }
            } else {
                $missatge = "El CV ha de ser obligatòriament en format PDF.";
            }
        } else {
            $missatge = "Si us plau, adjunta el teu CV en PDF.";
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
                ⏳ Aquesta oferta encara està <strong>pendent de validació</strong> per part d'un administrador i no és visible al públic.
            </div>
        <?php endif; ?>

        <div class="card">
            <div
                style="display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap;">
                <div>
                    <h1><?= htmlspecialchars($oferta['titol']) ?></h1>
                    <p class="subtitle" style="display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                        <strong><?= htmlspecialchars($oferta['empresa_nom']) ?></strong>
                        <?php if ($oferta['empresa_verificada'] == 1): ?>
                            <?php include __DIR__ . '/../includes/badge_verificada.php'; ?>
                        <?php endif; ?>
                    </p>
                </div>
                <?php if ($es_pendent): ?>
                    <span class="badge" style="background: #fef3c7; color: #92400e; border: 1px solid #fde68a;">⏳ Pendent de validar</span>
                <?php elseif ($tancada): ?>
                    <span class="badge badge-closed">Inscripció tancada</span>
                <?php else: ?>
                    <span class="badge badge-open">Oferta oberta</span>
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
                    <span><?= !empty($oferta['data_tancament']) ? date('d/m/Y', strtotime($oferta['data_tancament'])) : 'Sense data límit' ?></span>
                </div>
            </div>

            <!-- Descripció completa -->
            <h3 style="margin-top: 24px;">Descripció del lloc</h3>
            <div class="descripcio-formatada" style="margin-bottom: 28px; line-height: 1.65;">
                <?php
                $desc_neta = netejarHtmlOferta($oferta['descripcio']);
                // Compatibilitat amb ofertes antigues guardades en text pla (sense etiquetes HTML)
                echo ($desc_neta === strip_tags($desc_neta)) ? nl2br(htmlspecialchars($desc_neta)) : $desc_neta;
                ?>
            </div>

            <!-- Bloc d'inscripció -->
            <div style="border-top: 1px solid var(--border); padding-top: 20px;">
                <?php if ($tancada): ?>
                    <p style="color: #991b1b; font-weight: 500;">Aquesta oferta ja no admet noves candidatures (termini
                        finalitzat el <?= date('d/m/Y', strtotime($oferta['data_tancament'])) ?>).</p>
                <?php elseif (!isset($_SESSION['usuari_id'])): ?>
                    <p class="subtitle">Vols optar a aquest lloc de treball?</p>
                    <a href="auth.php" class="btn">Inicia sessió o registra't per inscriure't</a>
                <?php elseif ($_SESSION['rol'] === 'candidat'): ?>
                    <?php if ($ja_inscrit): ?>
                        <p style="color: #166534; font-weight: 600;">✓ Ja t'has inscrit correctament en aquesta oferta.</p>
                    <?php else: ?>
                        <h3>Inscriu-te a aquesta oferta</h3>
                        <form method="POST" enctype="multipart/form-data" style="margin-top: 12px;">

                            <!-- Preguntes de l'empresa -->
                            <?php if (!empty($preguntes)): ?>
                                <?php foreach ($preguntes as $idx => $p): ?>
                                    <label style="font-size: 0.92rem; font-weight: 500; display: block; margin-bottom: 6px;">
                                        <?= htmlspecialchars($p['text']) ?> *
                                    </label>
                                    <input type="<?= $p['tipus'] === 'number' ? 'number' : 'text' ?>" name="respostes[<?= $idx ?>]"
                                        placeholder="<?= $p['tipus'] === 'number' ? 'Introdueix un número' : 'La teva resposta' ?>"
                                        required>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <label style="font-size: 0.92rem; font-weight: 500; display: block; margin-bottom: 6px;">
                                Adjunta el teu currículum (PDF) *
                            </label>
                            <input type="file" name="cv" accept=".pdf" required>

                            <button type="submit" name="inscriure">Enviar candidatura</button>
                        </form>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="subtitle">Estàs navegant amb un compte de tipus
                        <strong><?= htmlspecialchars($_SESSION['rol']) ?></strong>. Només els candidats es poden inscriure a
                        les ofertes.</p>
                <?php endif; ?>
            </div>
        </div>
    </div>

</body>

</html>