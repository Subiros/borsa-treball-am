<?php
require __DIR__ . '/../config.php';

// Només accessible per a administradors
if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'admin') {
    header("Location: index.php");
    exit;
}

$missatge = '';
$error = '';

// Carregar tots els usuaris ordenats per nom
$stmtUsers = $pdo->query("SELECT id, nom, email, rol FROM usuaris ORDER BY nom ASC");
$tots_usuaris = $stmtUsers->fetchAll(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar_correu'])) {
    $tipus_destinatari = $_POST['tipus_destinatari'] ?? 'tots';
    $seleccionats = $_POST['usuaris_ids'] ?? [];
    $assumpte = trim($_POST['assumpte'] ?? '');
    $cos = trim($_POST['cos'] ?? '');
    $tambe_notificacio = isset($_POST['tambe_notificacio']);

    if ($assumpte === '' || $cos === '') {
        $error = "L'assumpte i el missatge del correu són obligatoris.";
    } else {
        // Filtrar destinataris finals
        $destinataris = [];
        foreach ($tots_usuaris as $u) {
            if ($tipus_destinatari === 'tots') {
                $destinataris[] = $u;
            } elseif ($tipus_destinatari === 'candidats' && $u['rol'] === 'candidat') {
                $destinataris[] = $u;
            } elseif ($tipus_destinatari === 'empreses' && $u['rol'] === 'empresa') {
                $destinataris[] = $u;
            } elseif ($tipus_destinatari === 'manual' && in_array((string)$u['id'], $seleccionats, true)) {
                $destinataris[] = $u;
            }
        }

        if (empty($destinataris)) {
            $error = "No has seleccionat cap destinatari vàlid.";
        } else {
            // Capçaleres estàndard UTF-8 per evitar problemes amb accents
            $domini = $_SERVER['HTTP_HOST'] ?? 'job.aulamagna.es';
            $remitent = "no-reply@" . preg_replace('/^www\./', '', $domini);

            $headers  = "MIME-Version: 1.0\r\n";
            $headers .= "Content-type: text/plain; charset=UTF-8\r\n";
            $headers .= "From: Borsa de Treball Aula Magna <" . $remitent . ">\r\n";
            $headers .= "Reply-To: " . ($_SESSION['email'] ?? $remitent) . "\r\n";

            $assumpte_codificat = '=?UTF-8?B?' . base64_encode($assumpte) . '?=';

            $enviats_ok = 0;
            $errors_enviament = 0;

            $stmtNotif = $pdo->prepare("INSERT INTO notificacions (usuari_id, titol, missatge, enllac) VALUES (?, ?, ?, ?)");

            foreach ($destinataris as $dest) {
                $cos_personalitzat = "Hola " . $dest['nom'] . ",\n\n" . $cos . "\n\n--\nBorsa de Treball: Aula Magna";

                if (@mail($dest['email'], $assumpte_codificat, $cos_personalitzat, $headers)) {
                    $enviats_ok++;
                } else {
                    $errors_enviament++;
                }

                // Si s'ha marcat l'opció, també s'envia com a notificació a la web
                if ($tambe_notificacio) {
                    $stmtNotif->execute([$dest['id'], $assumpte, $cos, "index.php"]);
                }
            }

            if ($enviats_ok > 0) {
                $missatge = "Correu enviat correctament a " . $enviats_ok . " " . ($enviats_ok === 1 ? "usuari" : "usuaris") . ".";
                if ($errors_enviament > 0) {
                    $missatge .= " (" . $errors_enviament . " no s'han pogut entregar pel servidor de correu).";
                }
            } else {
                $error = "El servidor no ha pogut enviar els correus (revisa la configuració SMTP / mail() del hosting).";
                if ($tambe_notificacio) {
                    $missatge = "Tot i l'error del correu extern, s'ha enviat la notificació interna als " . count($destinataris) . " usuaris.";
                }
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Enviar Correu - Panell Admin</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">
    <div style="margin-bottom: 16px;">
        <a href="admin.php" class="btn btn-outline" style="padding: 7px 14px; font-size: 0.88rem;">← Tornar al Panell Admin</a>
    </div>

    <?php if ($missatge): ?>
        <div class="alert"><?= htmlspecialchars($missatge) ?></div>
    <?php endif; ?>

    <?php if ($error): ?>
        <div class="alert" style="background: #fee2e2; color: #991b1b; border-color: #fecaca;">
            <?= htmlspecialchars($error) ?>
        </div>
    <?php endif; ?>

    <div class="card">
        <h1>Enviar correu electrònic</h1>
        <p class="subtitle">Envia comunicacions per email a tots els usuaris registrats, per rol o seleccionant-los manualment.</p>

        <form method="POST" style="margin-top: 16px;" onsubmit="return confirmarEnviament();">
            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">Destinataris *</label>
            <select name="tipus_destinatari" id="tipus_destinatari" onchange="toggleSeleccioManual()" style="margin-bottom: 14px;">
                <option value="tots">Tots els usuaris (<?= count($tots_usuaris) ?>)</option>
                <option value="candidats">Només Candidats (<?= count(array_filter($tots_usuaris, fn($u) => $u['rol'] === 'candidat')) ?>)</option>
                <option value="empreses">Només Empreses (<?= count(array_filter($tots_usuaris, fn($u) => $u['rol'] === 'empresa')) ?>)</option>
                <option value="manual">Seleccionar usuaris concretament...</option>
            </select>

            <!-- Caixa de selecció manual d'usuaris -->
            <div id="caixa-seleccio-manual" style="display: none; border: 1px solid var(--border); border-radius: 6px; padding: 12px; margin-bottom: 16px; background: var(--bg);">
                <div style="display: flex; gap: 8px; margin-bottom: 10px; flex-wrap: wrap; align-items: center;">
                    <input type="text" id="filtre-usuaris" placeholder="Cerca per nom o correu..." onkeyup="filtrarUsuaris()" style="flex: 1; min-width: 200px; margin-bottom: 0; padding: 8px 10px; font-size: 0.9rem;">
                    <button type="button" class="btn btn-outline" style="padding: 7px 12px; font-size: 0.82rem;" onclick="marcarVisibles(true)">Marcar tots</button>
                    <button type="button" class="btn btn-outline" style="padding: 7px 12px; font-size: 0.82rem;" onclick="marcarVisibles(false)">Desmarcar</button>
                </div>

                <div style="max-height: 240px; overflow-y: auto; background: var(--surface); border: 1px solid var(--border); border-radius: 6px; padding: 6px 10px;">
                    <?php foreach ($tots_usuaris as $u): ?>
                        <label class="item-usuari-check" data-cerca="<?= htmlspecialchars(mb_strtolower($u['nom'] . ' ' . $u['email'] . ' ' . $u['rol'])) ?>" style="display: flex; align-items: center; gap: 10px; padding: 7px 4px; border-bottom: 1px solid var(--border); cursor: pointer; font-size: 0.9rem;">
                            <input type="checkbox" name="usuaris_ids[]" value="<?= $u['id'] ?>" style="width: auto; margin-bottom: 0;">
                            <span style="flex: 1;">
                                <strong><?= htmlspecialchars($u['nom']) ?></strong>
                                <span style="color: var(--muted); font-size: 0.84rem;">(<?= htmlspecialchars($u['email']) ?>)</span>
                            </span>
                            <span class="badge" style="background: var(--brand-light); color: var(--brand); font-size: 0.75rem;">
                                <?= htmlspecialchars($u['rol']) ?>
                            </span>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">Assumpte del correu *</label>
            <input type="text" name="assumpte" placeholder="Ex: Noves ofertes publicades aquesta setmana a Aula Magna" required>

            <label style="display: block; font-size: 0.88rem; font-weight: 600; margin-bottom: 6px;">Missatge *</label>
            <textarea name="cos" rows="7" placeholder="Escriu aquí el contingut del correu (es saludarà automàticament cada usuari pel seu nom)..." required></textarea>

            <label style="display: flex; align-items: center; gap: 8px; font-size: 0.9rem; margin-bottom: 18px; cursor: pointer;">
                <input type="checkbox" name="tambe_notificacio" value="1" checked style="width: auto; margin-bottom: 0;">
                Enviar també com a notificació interna dins la web (campana)
            </label>

            <button type="submit" name="enviar_correu">Enviar correu electrònic</button>
        </form>
    </div>
</div>

<script>
function toggleSeleccioManual() {
    const tipus = document.getElementById('tipus_destinatari').value;
    const caixa = document.getElementById('caixa-seleccio-manual');
    caixa.style.display = (tipus === 'manual') ? 'block' : 'none';
}

function filtrarUsuaris() {
    const text = document.getElementById('filtre-usuaris').value.toLowerCase().trim();
    document.querySelectorAll('.item-usuari-check').forEach(item => {
        const dades = item.getAttribute('data-cerca');
        item.style.display = dades.includes(text) ? 'flex' : 'none';
    });
}

function marcarVisibles(estat) {
    document.querySelectorAll('.item-usuari-check').forEach(item => {
        if (item.style.display !== 'none') {
            item.querySelector('input[type="checkbox"]').checked = estat;
        }
    });
}

function confirmarEnviament() {
    const tipus = document.getElementById('tipus_destinatari');
    const textDest = tipus.options[tipus.selectedIndex].text;

    if (tipus.value === 'manual') {
        const marcats = document.querySelectorAll('input[name="usuaris_ids[]"]:checked').length;
        if (marcats === 0) {
            alert("Marca com a mínim un usuari de la llista.");
            return false;
        }
        return confirm("Vols enviar aquest correu als " + marcats + " usuaris seleccionats?");
    }

    return confirm("Vols enviar aquest correu a: " + textDest + "?");
}
</script>

</body>
</html>