<?php
// Detectem el codi d'error (des d'Apache RedirectStatus, paràmetre GET o resposta HTTP)
$codi = (int) ($_SERVER['REDIRECT_STATUS'] ?? $_GET['code'] ?? http_response_code());
if ($codi < 400) {
    $codi = 404;
}
http_response_code($codi);

// Textos dinàmics segons el tipus d'error
switch ($codi) {
    case 403:
        $etiqueta = "Accés restringit · Error 403";
        $titol = "No tens permisos per accedir aquí";
        $descripcio = "Aquesta secció és privada o requereix iniciar sessió amb un compte autoritzat per poder-la visualitzar.";
        break;
    case 500:
    case 502:
    case 503:
        $etiqueta = "Error del servidor · Error " . $codi;
        $titol = "Alguna cosa no ha anat bé";
        $descripcio = "S'ha produït un error temporal en processar la sol·licitud. Si us plau, torna-ho a intentar d'aquí a uns instants.";
        break;
    case 404:
    default:
        $codi = 404;
        $etiqueta = "Pàgina no trobada · Error 404";
        $titol = "Aquesta pàgina no existeix o s'ha mogut";
        $descripcio = "És possible que l'enllaç estigui trencat, que l'oferta ja s'hagi retirat o que l'adreça estigui mal escrita.";
        break;
}
?>
<!DOCTYPE html>
<html lang="ca">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($titol) ?> · Aula Magna Tarragona</title>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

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
            border: 1px solid rgba(255, 255, 255, .055);
            border-radius: 50%;
            top: -280px;
            right: -120px;
            pointer-events: none;
        }

        body::after {
            content: "";
            position: absolute;
            width: 700px;
            height: 700px;
            border: 1px solid rgba(255, 255, 255, .045);
            border-radius: 50%;
            bottom: -450px;
            left: -150px;
            pointer-events: none;
        }

        .error-card {
            position: relative;
            z-index: 1;
            background: #ffffff;
            border-radius: 20px;
            max-width: 580px;
            width: 100%;
            padding: 46px 38px;
            text-align: center;
            box-shadow: 0 20px 55px rgba(0, 0, 0, 0.25);
            animation: appear 0.65s ease both;
        }

        .error-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            background: #edf2f8;
            color: #233e66;
            padding: 8px 16px;
            border-radius: 50px;
            font-size: 12px;
            font-weight: 700;
            letter-spacing: 1.2px;
            text-transform: uppercase;
            margin-bottom: 22px;
        }

        .error-badge::before {
            content: "";
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #284b7a;
        }

        .error-code-big {
            font-size: clamp(54px, 8vw, 82px);
            font-weight: 900;
            line-height: 1;
            color: #172f53;
            letter-spacing: -2px;
            margin-bottom: 14px;
            animation: floatCode 3.5s ease-in-out infinite;
        }

        .error-code-big span {
            color: #345783;
        }

        h1 {
            color: #142541;
            font-size: clamp(22px, 3vw, 28px);
            font-weight: 800;
            margin-bottom: 14px;
            line-height: 1.25;
        }

        p.desc {
            color: #64748b;
            font-size: 0.98rem;
            line-height: 1.7;
            max-width: 460px;
            margin: 0 auto 30px;
        }

        .error-actions {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            flex-wrap: wrap;
        }

        .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 15px 28px;
            border-radius: 9px;
            background: #172f53;
            color: #ffffff;
            text-decoration: none;
            font-size: 14px;
            font-weight: 700;
            box-shadow: 0 7px 20px rgba(23, 47, 83, .2);
            transition: all .25s ease;
        }

        .btn-primary:hover {
            background: #284b7a;
            transform: translateY(-2px);
            box-shadow: 0 12px 25px rgba(23, 47, 83, .25);
        }

        .btn-primary svg {
            width: 18px;
            height: 18px;
            transition: transform .25s;
        }

        .btn-primary:hover svg {
            transform: translateX(4px);
        }

        .btn-secondary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 15px 22px;
            border-radius: 9px;
            background: #f1f5f9;
            color: #1e293b;
            text-decoration: none;
            font-size: 14px;
            font-weight: 600;
            transition: background .2s;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
        }

        .error-bottom {
            margin-top: 28px;
            padding-top: 20px;
            border-top: 1px solid #f1f5f9;
            font-size: 11px;
            color: #94a3b8;
            letter-spacing: .7px;
            text-transform: uppercase;
        }

        @keyframes appear {
            from {
                opacity: 0;
                transform: translateY(15px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes floatCode {

            0%,
            100% {
                transform: translateY(0);
            }

            50% {
                transform: translateY(-5px);
            }
        }

        @media (prefers-reduced-motion: reduce) {

            .error-card,
            .error-code-big,
            .btn-primary {
                animation: none !important;
                transition: none !important;
            }
        }
    </style>
</head>

<body>
    <div class="error-card">
        <div class="error-badge">
            <?= htmlspecialchars($etiqueta) ?>
        </div>

        <div class="error-code-big">
            <?= substr((string) $codi, 0, 1) ?><span><?= substr((string) $codi, 1, 1) ?></span><?= substr((string) $codi, 2, 1) ?>
        </div>

        <h1><?= htmlspecialchars($titol) ?></h1>
        <p class="desc">
            <?= htmlspecialchars($descripcio) ?>
        </p>

        <div class="error-actions">
            <a href="/ofertes" class="btn-primary">
                Tornar a les ofertes
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                    stroke-linejoin="round">
                    <path d="M5 12h14" />
                    <path d="m12 5 7 7-7 7" />
                </svg>
            </a>
            <a href="/inici" class="btn-secondary">
                Anar a l'inici
            </a>
        </div>

        <div class="error-bottom">
            Borsa de Treball · Aula Magna Tarragona
        </div>
    </div>
</body>

</html>