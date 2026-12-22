<?php
require __DIR__ . '/../config.php';

// Si no és candidat loguejat, redirigim a auth o index
if (!isset($_SESSION['usuari_id']) || $_SESSION['rol'] !== 'candidat') {
    header('Location: /auth');
    exit;
}

$nom_candidat = explode(' ', trim($_SESSION['nom'] ?? ''))[0] ?: 'candidat';
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ofertes personalitzades · Aula Magna</title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <style>
        .rec-container {
            max-width: 860px;
            margin: 36px auto;
            padding: 0 16px;
        }

        .rec-back {
            display: inline-block;
            font-size: 0.88rem;
            color: #475569;
            text-decoration: none;
            margin-bottom: 18px;
        }

        .rec-back:hover {
            color: #10213b;
            text-decoration: underline;
        }

        .rec-panel {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 28px;
        }

        .rec-status {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            font-weight: 600;
            color: #10213b;
            margin-bottom: 12px;
        }

        .rec-dot {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #10213b;
            animation: recPulse 1.1s infinite ease-in-out;
        }

        @keyframes recPulse {

            0%,
            100% {
                opacity: 0.25;
                transform: scale(0.85);
            }

            50% {
                opacity: 1;
                transform: scale(1.15);
            }
        }

        .rec-message {
            font-size: 1rem;
            color: #1e293b;
            line-height: 1.6;
            margin: 0 0 24px;
            min-height: 26px;
        }

        .rec-cursor {
            display: inline-block;
            width: 2px;
            height: 1em;
            background: #10213b;
            vertical-align: text-bottom;
            margin-left: 2px;
            animation: blink 0.8s infinite;
        }

        @keyframes blink {

            0%,
            50% {
                opacity: 1;
            }

            51%,
            100% {
                opacity: 0;
            }
        }

        .rec-list {
            display: flex;
            flex-direction: column;
            gap: 14px;
        }

        .rec-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-left: 3px solid #10213b;
            border-radius: 8px;
            padding: 18px 20px;
            opacity: 0;
            transform: translateY(10px);
            transition: opacity 0.35s ease, transform 0.35s ease;
        }

        .rec-card.visible {
            opacity: 1;
            transform: translateY(0);
        }

        .rec-card-top {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 12px;
            flex-wrap: wrap;
            margin-bottom: 8px;
        }

        .rec-card-title {
            font-size: 1.05rem;
            font-weight: 700;
            color: #10213b;
            text-decoration: none;
        }

        .rec-card-title:hover {
            text-decoration: underline;
        }

        .rec-card-meta {
            font-size: 0.85rem;
            color: #64748b;
            margin-top: 2px;
        }

        .rec-card-why {
            font-size: 0.9rem;
            color: #334155;
            line-height: 1.5;
            margin: 10px 0 0;
            padding-top: 10px;
            border-top: 1px solid #e2e8f0;
        }

        .rec-actions {
            margin-top: 22px;
            display: none;
            gap: 10px;
        }

        .rec-btn {
            background: #10213b;
            color: #fff;
            border: none;
            border-radius: 6px;
            padding: 9px 16px;
            font-size: 0.88rem;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
        }

        .rec-btn-outline {
            background: #fff;
            color: #10213b;
            border: 1px solid #cbd5e1;
        }
    </style>
</head>

<body>

    <?php include __DIR__ . '/../includes/header.php'; ?>

    <main class="rec-container">
        <a href="index.php" class="rec-back">&larr; Tornar a totes les ofertes</a>

        <div class="rec-panel">
            <div class="rec-status" id="rec-status">
                <span class="rec-dot" id="rec-dot"></span>
                <span id="rec-status-text">Analitzant el teu perfil...</span>
            </div>

            <p class="rec-message"><span id="rec-message"></span><span class="rec-cursor" id="rec-cursor"></span></p>

            <div class="rec-list" id="rec-list"></div>

            <div class="rec-actions" id="rec-actions">
                <button type="button" class="rec-btn" onclick="iniciarAnalisi()">Tornar a analitzar</button>
                <a href="/perfil" class="rec-btn rec-btn-outline">Actualitzar el meu perfil</a>
            </div>
        </div>
    </main>

    <script>
        function escriure(el, text, velocitat = 16) {
            return new Promise(resolve => {
                el.textContent = '';
                let i = 0;
                const timer = setInterval(() => {
                    el.textContent += text.charAt(i);
                    i++;
                    if (i >= text.length) {
                        clearInterval(timer);
                        resolve();
                    }
                }, velocitat);
            });
        }

        async function iniciarAnalisi() {
            const dot = document.getElementById('rec-dot');
            const statusText = document.getElementById('rec-status-text');
            const msgEl = document.getElementById('rec-message');
            const cursor = document.getElementById('rec-cursor');
            const listEl = document.getElementById('rec-list');
            const actionsEl = document.getElementById('rec-actions');

            dot.style.display = 'inline-block';
            cursor.style.display = 'inline-block';
            actionsEl.style.display = 'none';
            listEl.innerHTML = '';

            statusText.textContent = 'Analitzant el teu perfil...';
            await escriure(msgEl, 'Hola <?= htmlspecialchars($nom_candidat, ENT_QUOTES) ?>! Estic revisant la teva experiència i les ofertes on t\'has inscrit...', 18);

            try {
                const res = await fetch('/api/recomanacions_ia.php');
                const data = await res.json();

                // Petita pausa natural mentre "pensa"
                await new Promise(r => setTimeout(r, 700));
                dot.style.display = 'none';

                if (!data.ok || !data.ofertes || data.ofertes.length === 0) {
                    statusText.textContent = 'Anàlisi completada';
                    await escriure(msgEl, data.msg || 'De moment no he trobat ofertes noves que encaixin amb el teu perfil.', 16);
                    cursor.style.display = 'none';
                    actionsEl.style.display = 'flex';
                    return;
                }

                statusText.textContent = 'Recomanacions llestes';
                await escriure(msgEl, data.resum, 14);
                cursor.style.display = 'none';

                // Mostra les targetes una darrere l'altra
                data.ofertes.forEach((of, idx) => {
                    const card = document.createElement('div');
                    card.className = 'rec-card';
                    card.innerHTML = `
                <div class="rec-card-top">
                    <div>
                        <a class="rec-card-title" href="oferta.php?id=${of.id}">${of.titol}</a>
                        <div class="rec-card-meta">${of.empresa_nom} · ${of.ubicacio}${of.sou ? ' · ' + of.sou : ''}</div>
                    </div>
                    <a href="oferta.php?id=${of.id}" class="btn btn-outline" style="padding: 6px 14px; font-size: 0.84rem;">Veure oferta</a>
                </div>
                <p class="rec-card-why">${of.per_que}</p>
            `;
                    listEl.appendChild(card);
                    setTimeout(() => card.classList.add('visible'), idx * 180);
                });

                setTimeout(() => {
                    actionsEl.style.display = 'flex';
                }, data.ofertes.length * 180 + 200);
            } catch (err) {
                dot.style.display = 'none';
                cursor.style.display = 'none';
                statusText.textContent = 'Error';
                msgEl.textContent = 'No s\'han pogut carregar les recomanacions. Comprova la connexió o torna-ho a provar.';
                actionsEl.style.display = 'flex';
            }
        }

        document.addEventListener('DOMContentLoaded', iniciarAnalisi);
    </script>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

</body>

</html>