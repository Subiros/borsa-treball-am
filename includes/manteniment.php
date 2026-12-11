<?php
// Aquest fitxer s'inclou des de config.php quan el manteniment està actiu
$hora_text = !empty($hora_manteniment)
    ? "Torna-ho a provar a les <strong>" . htmlspecialchars($hora_manteniment) . "</strong>."
    : "Torna-ho a provar d'aquí a una estona.";
?>
<!DOCTYPE html>
<html lang="ca">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pàgina en manteniment · Borsa de Treball Aula Magna</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            min-height: 100vh;
            min-height: 100dvh;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #10213b;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 20px;
            overflow: hidden;
            position: relative;
        }
        body::before {
            content: "";
            position: absolute;
            width: 550px;
            height: 550px;
            border: 1px solid rgba(255,255,255,.06);
            border-radius: 50%;
            top: -280px;
            right: -120px;
            pointer-events: none;
        }
        .maint-card {
            position: relative;
            z-index: 1;
            background: #ffffff;
            border-radius: 20px;
            max-width: 540px;
            width: 100%;
            padding: 44px 36px;
            text-align: center;
            box-shadow: 0 20px 55px rgba(0, 0, 0, 0.25);
            animation: fadeUp 0.6s ease both;
        }
        .maint-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #fef3c7;
            color: #92400e;
            padding: 7px 15px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1px;
            text-transform: uppercase;
            margin-bottom: 22px;
        }
        .pulse-dot {
            width: 8px;
            height: 8px;
            background: #d97706;
            border-radius: 50%;
            animation: pulse 1.5s infinite;
        }
        .maint-icon {
            width: 64px;
            height: 64px;
            margin: 0 auto 20px;
            background: #edf2f8;
            color: #172f53;
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .maint-icon svg {
            width: 32px;
            height: 32px;
            animation: spinSlow 9s linear infinite;
        }
        h1 {
            color: #142541;
            font-size: 1.75rem;
            font-weight: 800;
            margin-bottom: 12px;
            line-height: 1.2;
        }
        p.desc {
            color: #64748b;
            font-size: 1rem;
            line-height: 1.65;
            margin-bottom: 24px;
        }
        .time-box {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 14px 18px;
            color: #1e293b;
            font-size: 0.98rem;
            margin-bottom: 26px;
        }
        .btn-retry {
            display: inline-block;
            background: #172f53;
            color: #ffffff;
            text-decoration: none;
            padding: 12px 26px;
            border-radius: 8px;
            font-size: 0.92rem;
            font-weight: 600;
            border: none;
            cursor: pointer;
            transition: background 0.2s, transform 0.2s;
        }
        .btn-retry:hover {
            background: #284b7a;
            transform: translateY(-2px);
        }
        @keyframes pulse {
            0%, 100% { transform: scale(1); opacity: 1; }
            50% { transform: scale(1.4); opacity: 0.5; }
        }
        @keyframes spinSlow {
            to { transform: rotate(360deg); }
        }
        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(15px); }
            to { opacity: 1; transform: translateY(0); }
        }
    </style>
</head>
<body>
    <div class="maint-card">
        <div class="maint-badge">
            <span class="pulse-dot"></span>
            Tasques de manteniment
        </div>

        <div class="maint-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <circle cx="12" cy="12" r="3"/>
                <path d="M19.4 15a1.65 1.65 0 0 0 .33 1.82l.06.06a2 2 0 0 1-2.83 2.83l-.06-.06a1.65 1.65 0 0 0-1.82-.33 1.65 1.65 0 0 0-1 1.51V21a2 2 0 0 1-4 0v-.09A1.65 1.65 0 0 0 9 19.4a1.65 1.65 0 0 0-1.82.33l-.06.06a2 2 0 0 1-2.83-2.83l.06-.06a1.65 1.65 0 0 0 .33-1.82 1.65 1.65 0 0 0-1.51-1H3a2 2 0 0 1 0-4h.09A1.65 1.65 0 0 0 4.6 9a1.65 1.65 0 0 0-.33-1.82l-.06-.06a2 2 0 0 1 2.83-2.83l.06.06a1.65 1.65 0 0 0 1.82.33H9a1.65 1.65 0 0 0 1-1.51V3a2 2 0 0 1 4 0v.09a1.65 1.65 0 0 0 1 1.51 1.65 1.65 0 0 0 1.82-.33l.06-.06a2 2 0 0 1 2.83 2.83l-.06.06a1.65 1.65 0 0 0-.33 1.82V9a1.65 1.65 0 0 0 1.51 1H21a2 2 0 0 1 0 4h-.09a1.65 1.65 0 0 0-1.51 1z"/>
            </svg>
        </div>

        <h1>Estem millorant la Borsa de Treball</h1>
        <p class="desc">
            Actualment estem realitzant tasques de manteniment i actualització a la plataforma d'Aula Magna.
        </p>

        <div class="time-box">
            <?= $hora_text ?>
        </div>

        <button type="button" class="btn-retry" onclick="window.location.reload()">Tornar a comprovar</button>
    </div>
</body>
</html>