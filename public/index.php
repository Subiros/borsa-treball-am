<?php
require __DIR__ . '/../config.php';

// Recollir paràmetres de cerca i filtres
$q = trim($_GET['q'] ?? '');
$ubicacio = trim($_GET['ubicacio'] ?? '');
$amb_sou = isset($_GET['amb_sou']) && $_GET['amb_sou'] === '1';
$nomes_obertes = isset($_GET['nomes_obertes']) && $_GET['nomes_obertes'] === '1';
$candidat_actual_id = (isset($_SESSION['usuari_id']) && $_SESSION['rol'] === 'candidat') ? (int)$_SESSION['usuari_id'] : 0;

// Construir la consulta dinàmicament
$sql = "
    SELECT o.*, u.nom AS empresa_nom, u.verificada AS empresa_verificada,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_inscrits,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id AND c.candidat_id = :cid) AS ja_inscrit
    FROM ofertes o 
    JOIN usuaris u ON o.empresa_id = u.id 
    WHERE o.validada = 1
";
$params = [':cid' => $candidat_actual_id];

if ($q !== '') {
    $sql .= " AND (o.titol LIKE :q OR u.nom LIKE :q OR o.descripcio LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($ubicacio !== '') {
    $sql .= " AND o.ubicacio LIKE :ubicacio";
    $params[':ubicacio'] = '%' . $ubicacio . '%';
}

if ($amb_sou) {
    $sql .= " AND o.sou IS NOT NULL AND o.sou != ''";
}

if ($nomes_obertes) {
    $sql .= " AND (o.data_tancament IS NULL OR o.data_tancament >= :avui)";
    $params[':avui'] = date('Y-m-d');
}

if ($q !== '') {
    $sql .= " AND (o.titol LIKE :q OR u.nom LIKE :q OR o.descripcio LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

$sql .= " ORDER BY o.creada_el DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$ofertes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hi_ha_filtres = ($q !== '' || $ubicacio !== '' || $amb_sou || $nomes_obertes);
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="container">
    <h1>Ofertes disponibles</h1>
    <p class="subtitle">Explora les vacants i entra a cada oferta per veure'n els detalls i inscriure't.</p>

    <!-- CERCADOR I FILTRES SENZILLS -->
    <form method="GET" action="index.php" style="display: flex; align-items: center; background: var(--surface); border: 1px solid var(--border); border-radius: 8px; padding: 5px 6px 5px 14px; gap: 8px; margin-bottom: 22px; box-shadow: 0 1px 3px rgba(0, 0, 0, 0.03);">
        <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Cerca ofertes per paraules clau..." style="border: none; margin: 0; padding: 8px 4px; flex: 1; min-width: 0; width: auto; background: transparent; outline: none;">
        <button type="submit" style="width: auto; margin: 0; padding: 8px 18px; font-size: 0.9rem; border-radius: 6px; flex-shrink: 0;">Cercar</button>
    </form>

    <script>
    function toggleFiltres() {
        const panel = document.getElementById('filtres-panel');
        panel.style.display = (panel.style.display === 'none') ? 'flex' : 'none';
    }
    </script>

    <!-- RESULTATS -->
    <?php if ($hi_ha_filtres): ?>
        <p class="subtitle" style="margin-bottom: 14px;">
            S'han trobat <strong><?= count($ofertes) ?></strong> <?= count($ofertes) === 1 ? 'oferta' : 'ofertes' ?> amb els filtres actuals.
        </p>
    <?php endif; ?>

    <?php if (empty($ofertes)): ?>
        <div class="card" style="text-align: center; padding: 36px 20px;">
            <p class="subtitle" style="margin-bottom: <?= $hi_ha_filtres ? '14px' : '0' ?>;">
                <?= $hi_ha_filtres ? 'No hi ha cap oferta que coincideixi amb la teva cerca.' : 'Encara no hi ha ofertes publicades.' ?>
            </p>
            <?php if ($hi_ha_filtres): ?>
                <a href="index.php" class="btn btn-outline">Veure totes les ofertes</a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <?php foreach ($ofertes as $oferta): ?>
            <?php 
            $avui = date('Y-m-d');
            $tancada = (!empty($oferta['data_tancament']) && $oferta['data_tancament'] < $avui);
            ?>
            <div class="card card-clickable oferta-reveal" onclick="window.location.href='oferta.php?id=<?= $oferta['id'] ?>'">
                <div style="display: flex; justify-content: space-between; align-items: flex-start; gap: 10px;">
                    <div>
                        <h3>
                            <a href="oferta.php?id=<?= $oferta['id'] ?>" style="color: inherit; text-decoration: none;">
                                <?= htmlspecialchars($oferta['titol']) ?>
                            </a>
                        </h3>
                        <p class="subtitle" style="margin-bottom: 12px; display: flex; align-items: center; gap: 8px; flex-wrap: wrap;">
                            <strong><?= htmlspecialchars($oferta['empresa_nom']) ?></strong>
                            <?php if ($oferta['empresa_verificada'] == 1): ?>
                                <?php include __DIR__ . '/../includes/badge_verificada.php'; ?>
                            <?php endif; ?>
                            <span>· <?= htmlspecialchars($oferta['ubicacio']) ?><?= !empty($oferta['sou']) ? ' · ' . htmlspecialchars($oferta['sou']) : '' ?></span>
                        </p>
                    </div>
                    <?php if ($tancada): ?>
                        <span class="badge badge-closed">Inscripció tancada</span>
                    <?php endif; ?>
                </div>

                <p class="text-clamp-3"><?php
                    $resum_pla = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($oferta['descripcio']))));
                    echo htmlspecialchars(mb_strimwidth($resum_pla, 0, 180, '...'));
                    ?>
                </p>

                <div class="card-footer">
                    <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
                        <span style="font-size: 0.88rem; color: var(--muted);">
                            <?= $oferta['total_inscrits'] ?> <?= $oferta['total_inscrits'] == 1 ? 'candidat inscrit' : 'candidats inscrits' ?>
                        </span>

                        <?php if ($oferta['ja_inscrit'] > 0): ?>
                            <span style="color: #166534; font-size: 0.85rem; font-weight: 600;">✓ Ja inscrit</span>
                        <?php endif; ?>
                    </div>

                    <a href="oferta.php?id=<?= $oferta['id'] ?>" class="btn btn-outline" style="padding: 8px 16px;">Veure oferta</a>
                </div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<script>
function iniciarAnimacioOfertes() {
    const targetes = document.querySelectorAll('.container .card.oferta-reveal');
    if (!targetes.length || !('IntersectionObserver' in window)) return;

    // 1. Reiniciem estat per assegurar que arrenquen des de opacity: 0
    let indexInicial = 0;
    targetes.forEach(card => {
        card.classList.remove('is-visible');
        card.style.transitionDelay = '0ms';
        card.offsetHeight; // Força al navegador a registrar l'estat ocult

        const rect = card.getBoundingClientRect();
        if (rect.top < window.innerHeight && rect.bottom > 0) {
            card.style.transitionDelay = `${indexInicial * 75}ms`;
            indexInicial++;
        }
    });

    // 2. Activem l'observador perquè les mostri progressivament
    const observador = new IntersectionObserver((entrades) => {
        entrades.forEach(entrada => {
            if (entrada.isIntersecting) {
                entrada.target.classList.add('is-visible');
            } else {
                entrada.target.style.transitionDelay = '0ms';
                entrada.target.classList.remove('is-visible');
            }
        });
    }, {
        threshold: 0.06,
        rootMargin: '0px 0px -10px 0px'
    });

    targetes.forEach(card => observador.observe(card));
}

// S'executa tant el primer cop com en recarregar (F5) o tornar enrere
window.addEventListener('pageshow', iniciarAnimacioOfertes);
</script>

</body>
</html>