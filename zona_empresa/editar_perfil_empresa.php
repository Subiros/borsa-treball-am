<?php
require __DIR__ . '/../config.php';

if (!isset($_SESSION['usuari_id'])) {
    header("Location: /auth?redirect=/zona_empresa/editar_perfil_empresa.php");
    exit;
}
if ($_SESSION['rol'] !== 'empresa') {
    header("Location: /ofertes");
    exit;
}

$empresa_id = (int) $_SESSION['usuari_id'];
$missatge = '';
$tipus_alerta = 'success';

// Funció auxiliar per validar i pujar imatges (JPG, PNG, WEBP)
function pujarImatgeEmpresa(array $fitxer, string $prefix, int $empresa_id): ?string {
    if ($fitxer['error'] !== UPLOAD_ERR_OK || $fitxer['size'] <= 0) {
        return null;
    }
    if ($fitxer['size'] > 4 * 1024 * 1024) { // Màxim 4 MB
        throw new RuntimeException("La imatge supera el límit màxim de 4 MB.");
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($fitxer['tmp_name']);
    $extensions = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/webp' => 'webp'
    ];
    if (!isset($extensions[$mime])) {
        throw new RuntimeException("Format no vàlid. Només s'accepten JPG, PNG o WEBP.");
    }

    $dir_fisic = dirname(__DIR__) . '/uploads/empreses/';
    if (!is_dir($dir_fisic)) {
        mkdir($dir_fisic, 0755, true);
    }

    $nom_fitxer = $prefix . '_' . $empresa_id . '_' . bin2hex(random_bytes(5)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($fitxer['tmp_name'], $dir_fisic . $nom_fitxer)) {
        throw new RuntimeException("No s'ha pogut desar la imatge al servidor.");
    }

    return '/uploads/empreses/' . $nom_fitxer;
}

// Llegir dades actuals
$stmt = $pdo->prepare("SELECT * FROM usuaris WHERE id = ?");
$stmt->execute([$empresa_id]);
$empresa = $stmt->fetch(PDO::FETCH_ASSOC);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom = trim($_POST['nom'] ?? '');
    $ubicacio = trim($_POST['ubicacio_empresa'] ?? '');
    $web = trim($_POST['web_empresa'] ?? '');
    $descripcio = trim($_POST['descripcio_empresa'] ?? '');

    if ($nom === '') {
        $missatge = "El nom de l'empresa és obligatori.";
        $tipus_alerta = 'error';
    } else {
        try {
            $nova_foto = $empresa['foto_perfil'];
            $nou_banner = $empresa['banner_perfil'];

            // Eliminar imatges si ho ha marcat
            if (isset($_POST['eliminar_foto']) && $nova_foto) {
                @unlink(dirname(__DIR__) . $nova_foto);
                $nova_foto = null;
            }
            if (isset($_POST['eliminar_banner']) && $nou_banner) {
                @unlink(dirname(__DIR__) . $nou_banner);
                $nou_banner = null;
            }

            // Pujar nova foto de perfil
            if (!empty($_FILES['foto_perfil']['name'])) {
                $ruta_pujada = pujarImatgeEmpresa($_FILES['foto_perfil'], 'logo', $empresa_id);
                if ($ruta_pujada) {
                    if ($nova_foto) @unlink(dirname(__DIR__) . $nova_foto);
                    $nova_foto = $ruta_pujada;
                }
            }

            // Pujar nou banner
            if (!empty($_FILES['banner_perfil']['name'])) {
                $ruta_banner = pujarImatgeEmpresa($_FILES['banner_perfil'], 'banner', $empresa_id);
                if ($ruta_banner) {
                    if ($nou_banner) @unlink(dirname(__DIR__) . $nou_banner);
                    $nou_banner = $ruta_banner;
                }
            }

            $stmtUpd = $pdo->prepare("
                UPDATE usuaris
                SET nom = ?, ubicacio_empresa = ?, web_empresa = ?, descripcio_empresa = ?, foto_perfil = ?, banner_perfil = ?
                WHERE id = ?
            ");
            $stmtUpd->execute([$nom, $ubicacio ?: null, $web ?: null, $descripcio ?: null, $nova_foto, $nou_banner, $empresa_id]);

            $_SESSION['nom'] = $nom;
            $_SESSION['foto_perfil'] = $nova_foto;

            // Recarreguem dades actualitzades
            $stmt->execute([$empresa_id]);
            $empresa = $stmt->fetch(PDO::FETCH_ASSOC);

            $missatge = "Perfil d'empresa actualitzat correctament.";
            $tipus_alerta = 'success';
        } catch (RuntimeException $e) {
            $missatge = $e->getMessage();
            $tipus_alerta = 'error';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfil d'Empresa · Gestió</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .preview-banner {
            width: 100%;
            height: 170px;
            border-radius: 12px 12px 0 0;
            background: linear-gradient(135deg, #10213b 0%, #234373 100%);
            background-size: cover;
            background-position: center;
        }
        .preview-avatar {
            width: 96px;
            height: 96px;
            border-radius: 16px;
            border: 4px solid #fff;
            background: #172f53;
            color: #fff;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            font-weight: 800;
            margin-top: -48px;
            margin-left: 22px;
            overflow: hidden;
            box-shadow: 0 4px 14px rgba(0,0,0,0.15);
        }
        .preview-avatar img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container" style="max-width: 820px;">
    <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 12px; margin-bottom: 18px;">
        <div>
            <h1 style="margin-bottom: 4px;">Perfil de l'Empresa</h1>
            <p class="subtitle" style="margin: 0;">Personalitza la imatge pública de la teva empresa que veuran els candidats.</p>
        </div>
        <div style="display: flex; gap: 10px;">
            <a href="/zona_empresa/perfil_empresa.php?id=<?= $empresa_id ?>" class="btn btn-outline">Veure perfil públic</a>
            <a href="/zona_empresa/empresa.php" class="btn btn-outline">&larr; Panell d'ofertes</a>
        </div>
    </div>

    <?php if ($missatge): ?>
        <div class="alert" style="<?= $tipus_alerta === 'error' ? 'background:#fee2e2; color:#991b1b; border-color:#fecaca;' : 'background:#dcfce7; color:#166534; border-color:#bbf7d0;' ?>">
            <?= htmlspecialchars($missatge) ?>
        </div>
    <?php endif; ?>

    <!-- PREVISUALITZACIÓ VISUAL ESTIL LINKEDIN -->
    <div class="card" style="padding: 0; overflow: hidden; margin-bottom: 22px;">
        <div id="preview-banner" class="preview-banner" <?php if (!empty($empresa['banner_perfil'])): ?>style="background-image: url('<?= htmlspecialchars($empresa['banner_perfil']) ?>');"<?php endif; ?>></div>
        <div style="padding-bottom: 18px;">
            <div id="preview-avatar" class="preview-avatar">
                <?php if (!empty($empresa['foto_perfil'])): ?>
                    <img src="<?= htmlspecialchars($empresa['foto_perfil']) ?>" alt="Logo">
                <?php else: ?>
                    <?= htmlspecialchars(mb_strtoupper(mb_substr($empresa['nom'], 0, 1))) ?>
                <?php endif; ?>
            </div>
            <div style="padding: 10px 22px 0;">
                <strong style="font-size: 1.15rem;"><?= htmlspecialchars($empresa['nom']) ?></strong>
                <p class="subtitle" style="margin: 2px 0 0; font-size: 0.85rem;">Previsualització de la capçalera del perfil</p>
            </div>
        </div>
    </div>

    <!-- FORMULARI D'EDICIÓ -->
    <div class="card">
        <form method="POST" enctype="multipart/form-data">
            <label style="font-weight: 600; display: block; margin-bottom: 6px;">Imatge de portada (Banner superior)</label>
            <input type="file" name="banner_perfil" accept="image/jpeg,image/png,image/webp" onchange="previsualitzarImatge(this, 'preview-banner', true)">
            <?php if (!empty($empresa['banner_perfil'])): ?>
                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; color: #b91c1c; margin-bottom: 16px; cursor: pointer;">
                    <input type="checkbox" name="eliminar_banner" value="1" style="width: auto; margin: 0;"> Eliminar banner actual
                </label>
            <?php endif; ?>

            <label style="font-weight: 600; display: block; margin-top: 10px; margin-bottom: 6px;">Logo / Foto de perfil de l'empresa</label>
            <input type="file" name="foto_perfil" accept="image/jpeg,image/png,image/webp" onchange="previsualitzarImatge(this, 'preview-avatar', false)">
            <?php if (!empty($empresa['foto_perfil'])): ?>
                <label style="display: inline-flex; align-items: center; gap: 6px; font-size: 0.85rem; color: #b91c1c; margin-bottom: 16px; cursor: pointer;">
                    <input type="checkbox" name="eliminar_foto" value="1" style="width: auto; margin: 0;"> Eliminar foto de perfil actual
                </label>
            <?php endif; ?>

            <hr style="border: none; border-top: 1px solid var(--border); margin: 20px 0;">

            <label style="font-weight: 600; display: block; margin-bottom: 6px;">Nom de l'empresa *</label>
            <input type="text" name="nom" value="<?= htmlspecialchars($empresa['nom']) ?>" required>

            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); gap: 14px;">
                <div>
                    <label style="font-weight: 600; display: block; margin-bottom: 6px;">Ubicació / Seu principal</label>
                    <input type="text" name="ubicacio_empresa" value="<?= htmlspecialchars($empresa['ubicacio_empresa'] ?? '') ?>" placeholder="Ex: Tarragona, Catalunya">
                </div>
                <div>
                    <label style="font-weight: 600; display: block; margin-bottom: 6px;">Lloc web</label>
                    <input type="text" name="web_empresa" value="<?= htmlspecialchars($empresa['web_empresa'] ?? '') ?>" placeholder="Ex: www.empresa.cat">
                </div>
            </div>

            <label style="font-weight: 600; display: block; margin-top: 6px; margin-bottom: 6px;">Descripció de l'empresa</label>
            <textarea name="descripcio_empresa" rows="6" placeholder="Explica a què es dedica la teva empresa, la vostra cultura, valors i què oferiu als candidats..."><?= htmlspecialchars($empresa['descripcio_empresa'] ?? '') ?></textarea>

            <button type="submit" style="width: 100%; margin-top: 10px;">Guardar canvis del perfil</button>
        </form>
    </div>
</div>

<script>
function previsualitzarImatge(input, targetId, esBanner) {
    if (!input.files || !input.files[0]) return;
    const reader = new FileReader();
    reader.onload = function(e) {
        const el = document.getElementById(targetId);
        if (esBanner) {
            el.style.backgroundImage = `url('${e.target.result}')`;
        } else {
            el.innerHTML = `<img src="${e.target.result}" alt="Previsualització">`;
        }
    };
    reader.readAsDataURL(input.files[0]);
}
</script>

</body>
</html>