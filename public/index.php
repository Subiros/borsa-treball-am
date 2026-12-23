<?php
require __DIR__ . '/../config.php';

// Mapa de províncies -> paraules clau (municipis, barris i comarques)
$mapa_provincies = [
    'Tarragona' => [
        'Tarragona',
        'La Mora',
        'Tamarit',
        'Torreforta',
        'Bonavista',
        'Reus',
        'Salou',
        'Cambrils',
        'Vila-seca',
        'Valls',
        'El Vendrell',
        'Tortosa',
        'Amposta',
        'Calafell',
        'Torredembarra',
        'Altafulla',
        'Constantí',
        'Riudoms',
        'Montblanc',
        'Deltebre',
        'La Ràpita',
        'Tarragonès',
        'Baix Camp',
        'Baix Penedès',
        'Alt Camp',
        'Baix Ebre',
        'Montsià',
        'Conca de Barberà',
        'Priorat',
        'Ribera d\'Ebre',
        'Terra Alta'
    ],
    'Barcelona' => [
        'Barcelona',
        'L\'Hospitalet',
        'Badalona',
        'Terrassa',
        'Sabadell',
        'Mataró',
        'Santa Coloma',
        'Cornellà',
        'Sant Boi',
        'Sant Cugat',
        'Rubí',
        'Manresa',
        'Vilanova i la Geltrú',
        'Viladecans',
        'El Prat',
        'Granollers',
        'Cerdanyola',
        'Mollet',
        'Vic',
        'Igualada',
        'Gavà',
        'Castelldefels',
        'Barcelonès',
        'Vallès Occidental',
        'Vallès Oriental',
        'Baix Llobregat',
        'Maresme',
        'Garraf',
        'Bages',
        'Osona',
        'Anoia'
    ],
    'Girona' => [
        'Girona',
        'Figueres',
        'Blanes',
        'Lloret',
        'Olot',
        'Salt',
        'Palafrugell',
        'Sant Feliu de Guíxols',
        'Roses',
        'Banyoles',
        'Palamós',
        'Castelló d\'Empúries',
        'Gironès',
        'Alt Empordà',
        'Baix Empordà',
        'La Selva',
        'Garrotxa',
        'Pla de l\'Estany',
        'Ripollès',
        'Cerdanya'
    ],
    'Lleida' => [
        'Lleida',
        'Tàrrega',
        'Balaguer',
        'Mollerussa',
        'La Seu d\'Urgell',
        'Cervera',
        'Vielha',
        'Almacelles',
        'Alcarràs',
        'Segrià',
        'Urgell',
        'Noguera',
        'Pla d\'Urgell',
        'Segarra',
        'Alt Urgell',
        'Pallars',
        'Val d\'Aran',
        'Solsonès',
        'Garrigues'
    ],
    'Remot / Teletreball' => [
        'Remot',
        'Teletreball',
        'Teletrabajo',
        'Remote',
        'Online',
        'Híbrid',
        'Hibrid'
    ]
];

// Recollir paràmetres de cerca i filtres
$q = trim($_GET['q'] ?? '');
$ubicacio = trim($_GET['ubicacio'] ?? '');
$amb_sou = isset($_GET['amb_sou']) && $_GET['amb_sou'] === '1';
$nomes_obertes = isset($_GET['nomes_obertes']) && $_GET['nomes_obertes'] === '1';
$candidat_actual_id = (isset($_SESSION['usuari_id']) && $_SESSION['rol'] === 'candidat') ? (int)$_SESSION['usuari_id'] : 0;

// 1. Determinar columnes segons l'amplada detectada (per defecte 3 en escriptori)
$cols = (int) ($_COOKIE['grid_cols'] ?? 3);
if (!in_array($cols, [1, 2, 3], true)) {
    $cols = 3;
}
// Sempre 10 files completes: 30 (3 cols), 20 (2 cols) o 10 (1 col)
$per_pagina = $cols * 10;
$pag = max(1, (int) ($_GET['pag'] ?? 1));

// 2. Construir el filtre WHERE compartit per al recompte i per als resultats
$where_sql = " WHERE o.validada = 1";
$params = [];

if ($q !== '') {
    $where_sql .= " AND (o.titol LIKE :q OR u.nom LIKE :q OR o.descripcio LIKE :q)";
    $params[':q'] = '%' . $q . '%';
}

if ($ubicacio !== '') {
    if (isset($mapa_provincies[$ubicacio])) {
        $conds_ubi = [];
        foreach ($mapa_provincies[$ubicacio] as $idx => $terme) {
            $param_name = ':ubi_' . $idx;
            $conds_ubi[] = "o.ubicacio LIKE $param_name";
            $params[$param_name] = '%' . $terme . '%';
        }
        $where_sql .= " AND (" . implode(' OR ', $conds_ubi) . ")";
    } else {
        // Fallback per si algú cerca manualment un poble concret per URL
        $where_sql .= " AND o.ubicacio LIKE :ubicacio";
        $params[':ubicacio'] = '%' . $ubicacio . '%';
    }
}

if ($amb_sou) {
    $where_sql .= " AND o.sou IS NOT NULL AND o.sou != ''";
}

if ($nomes_obertes) {
    $where_sql .= " AND (o.data_tancament IS NULL OR o.data_tancament >= :avui)";
    $params[':avui'] = date('Y-m-d');
}

// 3. Comptar total d'ofertes per calcular la paginació
$sqlCount = "SELECT COUNT(*) FROM ofertes o JOIN usuaris u ON o.empresa_id = u.id" . $where_sql;
$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);
$total_ofertes = (int) $stmtCount->fetchColumn();

$total_pags = max(1, (int) ceil($total_ofertes / $per_pagina));
if ($pag > $total_pags) {
    $pag = $total_pags;
}
$offset = ($pag - 1) * $per_pagina;

// 4. Consulta principal amb paginació (10 files)
$sql = "
    SELECT o.*, u.nom AS empresa_nom, u.verificada AS empresa_verificada,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id) AS total_inscrits,
    (SELECT COUNT(*) FROM candidatures c WHERE c.oferta_id = o.id AND c.candidat_id = :cid) AS ja_inscrit
    FROM ofertes o 
    JOIN usuaris u ON o.empresa_id = u.id 
    $where_sql
    ORDER BY o.creada_el DESC
    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':cid', $candidat_actual_id, PDO::PARAM_INT);
foreach ($params as $clau => $valor) {
    $stmt->bindValue($clau, $valor);
}
$stmt->bindValue(':limit', $per_pagina, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$ofertes = $stmt->fetchAll(PDO::FETCH_ASSOC);

$hi_ha_filtres = ($q !== '' || $ubicacio !== '' || $amb_sou || $nomes_obertes);

// Funció auxiliar per construir URLs de paginació mantenint els filtres
function urlPaginacio(int $num_pag): string
{
    $query = $_GET;
    $query['pag'] = $num_pag;
    return '?' . http_build_query($query);
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Borsa de Treball</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <script>
        (function() {
            function calcularColumnes() {
                const w = window.innerWidth;
                if (w <= 680) return 1;
                if (w <= 1100) return 2;
                return 3;
            }

            const colsActuals = calcularColumnes();
            const match = document.cookie.match(/(?:^|;\s*)grid_cols=(\d)/);
            const colsGuardades = match ? parseInt(match[1], 10) : null;

            if (colsGuardades !== colsActuals) {
                document.cookie = "grid_cols=" + colsActuals + "; path=/; max-age=86400; SameSite=Lax";
                if (!sessionStorage.getItem('grid_synced_' + colsActuals)) {
                    sessionStorage.setItem('grid_synced_' + colsActuals, '1');
                    window.location.reload();
                }
            }
        })();
    </script>
    <style>
        /* Ampliem el contenidor principal per encabir barra lateral + targetes */
        .container.container-ofertes {
            max-width: 1320px;
        }

        /* Layout de 2 columnes: Filtres (esquerra) + Ofertes (dreta) */
        .ofertes-layout {
            display: grid;
            grid-template-columns: 260px 1fr;
            gap: 24px;
            align-items: start;
            margin-top: 20px;
        }

        .filtres-sidebar {
            background: var(--surface, #ffffff);
            border: 1px solid var(--border, #e2e8f0);
            border-radius: 10px;
            padding: 18px;
            position: sticky;
            top: 84px;
        }

        .filtres-sidebar h3 {
            font-size: 0.95rem;
            color: #10213b;
            margin: 0 0 14px;
            padding-bottom: 10px;
            border-bottom: 1px solid var(--border, #e2e8f0);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .filtre-grup {
            margin-bottom: 14px;
        }

        .filtre-grup label {
            display: block;
            font-size: 0.82rem;
            font-weight: 600;
            color: #475569;
            margin-bottom: 6px;
        }

        .filtre-grup input[type="text"],
        .filtre-grup select {
            width: 100%;
            padding: 8px 10px;
            font-size: 0.88rem;
            border: 1px solid var(--border, #cbd5e1);
            border-radius: 6px;
            background: #fff;
            color: var(--text, #0f172a);
            margin: 0;
        }

        .filtre-check {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.86rem;
            color: var(--text, #334155);
            cursor: pointer;
            margin-bottom: 10px;
        }

        .filtre-check input[type="checkbox"] {
            width: auto;
            margin: 0;
            cursor: pointer;
        }

        .filtres-accions {
            display: flex;
            flex-direction: column;
            gap: 8px;
            margin-top: 16px;
        }

        .filtres-netejar {
            text-align: center;
            font-size: 0.83rem;
            color: #64748b;
            text-decoration: none;
        }

        .filtres-netejar:hover {
            color: #10213b;
            text-decoration: underline;
        }

        /* Contenidor Flex: 3 per fila en escriptori, i mai queda 1 sola (sempre grups de 3 o 2) */
        .ofertes-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 20px;
            align-items: stretch;
        }

        .ofertes-grid .card.oferta-card {
            flex: 1 1 calc((100% - 40px) / 3);
            min-width: 280px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            margin-bottom: 0;
        }

        /* Si hi ha 4, 7, 10, 13... ofertes (residu 1 en files de 3):
           les 2 últimes es reparteixen al 50% perquè mai quedi 1 sola */
        @media (min-width: 1101px) {
            .ofertes-grid .card.oferta-card:nth-child(3n+1):nth-last-child(1),
            .ofertes-grid .card.oferta-card:nth-child(3n):nth-last-child(2) {
                flex: 1 1 calc((100% - 20px) / 2);
            }

            .ofertes-grid .card.oferta-card:only-child {
                flex: 1 1 100%;
            }
        }

        .ofertes-grid .card.oferta-card .card-footer {
            margin-top: auto;
            padding-top: 14px;
        }

        /* Pantalla mitjana / tauleta: 2 columnes (20 ofertes = 10 files) */
        @media (max-width: 1100px) {
            .ofertes-grid .card.oferta-card {
                flex: 1 1 calc((100% - 20px) / 2);
                min-width: 260px;
            }
        }

        /* Mòbil: filtres a sobre i 1 columna sempre (10 ofertes = 10 files) */
        @media (max-width: 860px) {
            .ofertes-layout {
                grid-template-columns: 1fr;
            }

            .filtres-sidebar {
                position: static;
            }
        }

        @media (max-width: 680px) {
            .ofertes-grid .card.oferta-card {
                flex: 1 1 100%;
                min-width: 0;
            }
        }

        /* Estils de paginació */
        .paginacio {
            display: flex;
            justify-content: center;
            align-items: center;
            gap: 8px;
            margin-top: 32px;
            margin-bottom: 12px;
            flex-wrap: wrap;
        }

        .paginacio a,
        .paginacio span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 38px;
            height: 38px;
            padding: 0 12px;
            border-radius: 8px;
            font-size: 0.9rem;
            font-weight: 600;
            text-decoration: none;
            border: 1px solid var(--border);
            background: var(--surface);
            color: var(--text);
            transition: all 0.2s;
        }

        .paginacio a:hover {
            border-color: var(--primary, #172f53);
            background: #f1f5f9;
        }

        .paginacio span.activa {
            background: var(--primary, #172f53);
            color: #ffffff;
            border-color: var(--primary, #172f53);
        }

        .paginacio span.desactivada {
            opacity: 0.45;
            pointer-events: none;
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <div class="container container-ofertes">
        <h1>Ofertes disponibles</h1>
        <p class="subtitle">Explora les vacants i entra a cada oferta per veure'n els detalls i inscriure't.</p>

        <div class="ofertes-layout">
            <!-- BARRA LATERAL DE FILTRES -->
            <aside class="filtres-sidebar">
                <h3>
                    Filtres
                    <?php if ($hi_ha_filtres): ?>
                        <a href="index.php" style="font-size: 0.78rem; font-weight: 500; color: #2563eb; text-decoration: none;">Netejar</a>
                    <?php endif; ?>
                </h3>

                <form method="GET" action="index.php">
                    <div class="filtre-grup">
                        <label for="f-q">Paraula clau</label>
                        <input type="text" id="f-q" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Títol, empresa o text...">
                    </div>

                    <div class="filtre-grup">
                        <label for="f-ubi">Província / Modalitat</label>
                        <select id="f-ubi" name="ubicacio" onchange="this.form.submit()">
                            <option value="">Totes les províncies</option>
                            <?php foreach (array_keys($mapa_provincies) as $prov): ?>
                                <option value="<?= htmlspecialchars($prov) ?>" <?= $ubicacio === $prov ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($prov) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="filtre-grup" style="margin-top: 16px;">
                        <label class="filtre-check">
                            <input type="checkbox" name="amb_sou" value="1" <?= $amb_sou ? 'checked' : '' ?> onchange="this.form.submit()">
                            Només amb sou indicat
                        </label>
                        <label class="filtre-check">
                            <input type="checkbox" name="nomes_obertes" value="1" <?= $nomes_obertes ? 'checked' : '' ?> onchange="this.form.submit()">
                            Només inscripció oberta
                        </label>
                    </div>

                    <div class="filtres-accions">
                        <button type="submit" style="width: 100%; margin: 0; padding: 9px 14px; font-size: 0.9rem;">Aplicar filtres</button>
                        <?php if ($hi_ha_filtres): ?>
                            <a href="index.php" class="filtres-netejar">Esborrar tots els filtres</a>
                        <?php endif; ?>
                    </div>
                </form>
                <?php if ($candidat_actual_id > 0): ?>
                    <a href="/recomanacions.php" style="display: block; text-align: center; margin-top: 10px; padding: 9px 14px; background: #10213b; color: #ffffff; border-radius: 6px; font-size: 0.88rem; font-weight: 600; text-decoration: none; transition: opacity 0.15s;">
                        Cercar ofertes personalitzades
                    </a>
                <?php endif; ?>
            </aside>

            <!-- RESULTATS -->
            <main>
                <?php if ($hi_ha_filtres): ?>
                    <p class="subtitle" style="margin-bottom: 14px;">
                        S'han trobat <strong><?= $total_ofertes ?></strong> <?= $total_ofertes === 1 ? 'oferta' : 'ofertes' ?> amb els filtres actuals.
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
                    <div class="ofertes-grid">
                        <?php foreach ($ofertes as $oferta): ?>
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
                            <div class="card card-clickable oferta-card oferta-reveal" onclick="window.location.href='oferta.php?id=<?= $oferta['id'] ?>'">
                                <div>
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
                                        <?php elseif ($dies_restants !== null && $dies_restants <= 10): ?>
                                            <span class="badge badge-dies">Queda poc!</span>
                                        <?php else: ?>
                                            <span class="badge badge-open">Inscripció oberta</span>
                                        <?php endif; ?>
                                    </div>

                                    <p class="text-clamp-3"><?php
                                                            $resum_pla = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($oferta['descripcio']))));
                                                            echo htmlspecialchars(mb_strimwidth($resum_pla, 0, 180, '...'));
                                                            ?>
                                    </p>
                                </div>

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
                    </div>

                    <!-- PAGINACIÓ (10 files: 30 / 20 / 10 ofertes per pàgina) -->
                    <?php if ($total_pags > 1): ?>
                        <nav class="paginacio" aria-label="Paginació d'ofertes">
                            <?php if ($pag > 1): ?>
                                <a href="<?= htmlspecialchars(urlPaginacio($pag - 1)) ?>">&laquo; Anterior</a>
                            <?php else: ?>
                                <span class="desactivada">&laquo; Anterior</span>
                            <?php endif; ?>

                            <?php
                            $inici_rang = max(1, $pag - 2);
                            $fi_rang = min($total_pags, $pag + 2);
                            for ($i = $inici_rang; $i <= $fi_rang; $i++):
                            ?>
                                <?php if ($i === $pag): ?>
                                    <span class="activa"><?= $i ?></span>
                                <?php else: ?>
                                    <a href="<?= htmlspecialchars(urlPaginacio($i)) ?>"><?= $i ?></a>
                                <?php endif; ?>
                            <?php endfor; ?>

                            <?php if ($pag < $total_pags): ?>
                                <a href="<?= htmlspecialchars(urlPaginacio($pag + 1)) ?>">Següent &raquo;</a>
                            <?php else: ?>
                                <span class="desactivada">Següent &raquo;</span>
                            <?php endif; ?>
                        </nav>
                    <?php endif; ?>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <script>
        function iniciarAnimacioOfertes() {
            const targetes = document.querySelectorAll('.container .card.oferta-reveal');
            if (!targetes.length || !('IntersectionObserver' in window)) return;

            let indexInicial = 0;
            targetes.forEach(card => {
                card.classList.remove('is-visible');
                card.style.transitionDelay = '0ms';
                card.offsetHeight;

                const rect = card.getBoundingClientRect();
                if (rect.top < window.innerHeight && rect.bottom > 0) {
                    card.style.transitionDelay = `${indexInicial * 55}ms`;
                    indexInicial++;
                }
            });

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

        window.addEventListener('pageshow', iniciarAnimacioOfertes);

        // Si l'usuari redimensiona la finestra i canvia de 1/2/3 columnes, sincronitza el límit de 10 files
        let timerResize;
        window.addEventListener('resize', () => {
            clearTimeout(timerResize);
            timerResize = setTimeout(() => {
                const w = window.innerWidth;
                const novesCols = (w <= 680) ? 1 : (w <= 1100 ? 2 : 3);
                const match = document.cookie.match(/(?:^|;\s*)grid_cols=(\d)/);
                const actuals = match ? parseInt(match[1], 10) : 3;
                if (novesCols !== actuals) {
                    document.cookie = "grid_cols=" + novesCols + "; path=/; max-age=86400; SameSite=Lax";
                    window.location.reload();
                }
            }, 300);
        });
    </script>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>

</html>