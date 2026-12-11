<?php
require __DIR__ . '/../config.php';
?>
<!DOCTYPE html>
<html lang="ca">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Borsa de Treball | Aula Magna Tarragona</title>

<link rel="stylesheet" href="/assets/css/style.css">

<style>
/* CONFIGURACIÓ GENERAL */

* {
    box-sizing: border-box;
}

html, body {
    width: 100%;
    height: 100%;
    margin: 0;
    padding: 0;
}

body {
    height: 100vh;
    height: 100dvh;
    display: flex;
    flex-direction: column;
    overflow: hidden;
    background: #10213b;
}

/* FONS BLAU FOSC */

.home-wrapper {
    flex: 1;
    min-height: 0;
    width: 100%;
    display: flex;
    align-items: stretch;
    justify-content: center;
    padding: 15px 25px;
    position: relative;
    overflow: hidden;
    background: #10213b;
}

/* DECORACIÓ DEL FONS */

.home-wrapper::before {
    content: "";
    position: absolute;
    width: 550px;
    height: 550px;
    border: 1px solid rgba(255,255,255,.055);
    border-radius: 50%;
    top: -300px;
    right: -100px;
    pointer-events: none;
}

.home-wrapper::after {
    content: "";
    position: absolute;
    width: 700px;
    height: 700px;
    border: 1px solid rgba(255,255,255,.045);
    border-radius: 50%;
    bottom: -450px;
    left: -150px;
    pointer-events: none;
}

/* QUADRE PRINCIPAL */

.home-card {
    position: relative;
    z-index: 1;

    width: 100%;
    max-width: 1500px;
    height: 100%;
    min-height: 0;

    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;

    background: #ffffff;
    border-radius: 20px;
    padding: 20px 40px;

    box-shadow: 0 15px 50px rgba(0,0,0,.15);
    animation: appear .7s ease both;
}

.home-card h1 {
    font-size: clamp(38px, 4vw, 60px);
    font-weight: 800;
    line-height: 1.12;
    min-height: 2.24em; /* Reserva l'espai de les 2 línies perquè el botó no salti */
    letter-spacing: normal;

    color: #142541;
    margin: 0;
}

/* ETIQUETA */

.home-label {
    display: inline-flex;
    align-items: center;
    gap: 10px;

    padding: 9px 16px;
    border-radius: 50px;

    background: #edf2f8;
    color: #233e66;

    font-size: 12px;
    font-weight: 700;
    letter-spacing: 1.5px;
    text-transform: uppercase;

    margin-bottom: 25px;
}

.home-label::before {
    content: "";
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: #284b7a;
}

/* TITULAR */

.home-card h1 {
    font-size: clamp(38px, 4vw, 60px);
    font-weight: 800;
    line-height: 1.12;
    letter-spacing: normal;

    color: #142541;
    margin: 0;
}

.home-card h1 a {
    text-decoration: none;
    color: inherit;
}

.home-card h1 span.accent {
    color: #345783;
}

/* CURSOR EFECTE ESCRIPTURA */

.typing-cursor {
    display: inline-block;
    width: 3px;
    height: 0.9em;
    background-color: #345783;
    margin-left: 2px;
    vertical-align: -0.08em;
    border-radius: 2px;
    animation: blinkCursor 0.75s steps(2, start) infinite;
}

.typing-cursor.cursor-sm {
    width: 2px;
    height: 1.05em;
    vertical-align: -0.15em;
    background-color: #64748b;
}

.typing-cursor.hidden {
    display: none;
}

@keyframes blinkCursor {
    0%, 49% { opacity: 1; }
    50%, 100% { opacity: 0; }
}

/* DESCRIPCIÓ */

.home-description {
    max-width: 680px;
    margin: 20px auto 28px;

    color: #64748b;
    font-size: clamp(14px, 1.3vw, 17px);
    line-height: 1.8;
}

/* BOTÓ PRINCIPAL */

.home-button {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 18px;

    padding: 18px 34px;
    border-radius: 9px;

    background: #172f53;
    color: white;
    text-decoration: none;

    font-size: 14px;
    font-weight: 700;

    box-shadow: 0 7px 20px rgba(23,47,83,.2);
    transition: all .25s ease;
}

.home-button:hover {
    background: #284b7a;
    transform: translateY(-3px);
    box-shadow: 0 12px 25px rgba(23,47,83,.25);
}

.home-button svg {
    width: 20px;
    height: 20px;
    transition: transform .25s;
}

.home-button:hover svg {
    transform: translateX(5px);
}

/* SEPARADOR */

.home-divider {
    width: 65px;
    height: 3px;

    background: #b6c5d8;
    border-radius: 5px;

    margin: 30px auto 25px;
}

/* TARGETES INFORMATIVES */

.home-features {
    width: 100%;
    max-width: 850px;

    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 18px;
}

.home-feature {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 13px;

    padding: 18px 12px;

    background: #f7f9fc;
    border: 1px solid #e8edf4;
    border-radius: 12px;

    text-align: left;
    transition: all .25s ease;
}

.home-feature:hover {
    background: #edf2f8;
    border-color: #cbd7e6;
    transform: translateY(-3px);
}

.feature-icon {
    width: 43px;
    height: 43px;
    flex-shrink: 0;

    border-radius: 11px;
    background: #e6edf6;
    color: #233e66;

    display: flex;
    align-items: center;
    justify-content: center;
}

.feature-icon svg {
    width: 21px;
    height: 21px;
}

.feature-title {
    color: #172f53;
    font-size: 13px;
    font-weight: 700;
}

.feature-text {
    color: #8491a3;
    font-size: 11px;
    margin-top: 5px;
}

/* TEXT INFERIOR */

.home-bottom {
    margin-top: 25px;

    font-size: 11px;
    color: #94a3b8;
    letter-spacing: .7px;
}

/* ANIMACIÓ */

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

/* ORDINADORS */

@media (min-width: 851px) {
    .home-wrapper {
        padding: 25px 35px;
    }

    .home-card {
        padding: 35px 50px;
    }

    .home-card h1 {
        font-size: clamp(38px, 4vw, 60px);
        line-height: 1.12;
    }

    .home-description {
        margin: 20px auto 28px;
    }

    .home-divider {
        margin: 30px auto 25px;
    }

    .home-bottom {
        margin-top: 25px;
    }
}

/* TAULETES */

@media (max-width: 850px) {
    .home-wrapper {
        padding: 18px;
    }

    .home-card {
        padding: 35px 25px;
    }

    .home-features {
        gap: 10px;
    }

    .home-feature {
        flex-direction: column;
        text-align: center;
        padding: 15px 8px;
    }
}

/* MÒBILS */

@media (max-width: 550px) {
    .home-wrapper {
        padding: 12px;
    }

    .home-card {
        border-radius: 15px;
        padding: 25px 17px;
    }

    .home-card h1 {
        font-size: clamp(32px, 9vw, 45px);
        min-height: 3.36em; /* Reserva 3 línies en pantalles estretes */
        letter-spacing: normal;
    }

    .home-label {
        font-size: 10px;
        margin-bottom: 23px;
    }

    .home-card h1 {
        font-size: clamp(32px, 9vw, 45px);
        letter-spacing: normal;
    }

    .home-description {
        margin: 19px auto 25px;
        font-size: 13px;
        line-height: 1.65;
    }

    .home-button {
        padding: 15px 23px;
        font-size: 13px;
    }

    .home-divider {
        margin: 28px auto 22px;
    }

    .home-features {
        gap: 7px;
    }

    .home-feature {
        padding: 10px 4px;
        gap: 7px;
    }

    .feature-icon {
        width: 34px;
        height: 34px;
    }

    .feature-title {
        font-size: 10px;
    }

    .feature-text {
        display: none;
    }

    .home-bottom {
        margin-top: 22px;
        font-size: 9px;
    }
}

/* PANTALLES AMB POCA ALÇADA */

@media (max-height: 700px) {
    .home-wrapper {
        padding-top: 12px;
        padding-bottom: 12px;
    }

    .home-card {
        padding-top: 18px;
        padding-bottom: 18px;
    }

    .home-label {
        margin-bottom: 12px;
    }

    .home-description {
        margin: 12px auto 16px;
    }

    .home-divider {
        margin: 17px auto 14px;
    }

    .home-bottom {
        margin-top: 14px;
    }

    .home-feature {
        padding: 11px;
    }
}

/* ACCESSIBILITAT */

@media (prefers-reduced-motion: reduce) {
    *, *::before, *::after {
        animation: none !important;
        transition: none !important;
    }

    .typing-cursor {
        display: none !important;
    }
}

@media (min-width: 551px) and (max-height: 850px) {
    .home-wrapper {
        padding: 10px 20px;
    }

    .home-card {
        padding: 15px 30px;
    }

    .home-label {
        margin-bottom: 12px;
    }

    .home-description {
        margin: 12px auto 18px;
    }

    .home-divider {
        margin: 18px auto 15px;
    }

    .home-features {
        gap: 12px;
    }

    .home-feature {
        padding: 12px;
    }

    .home-bottom {
        margin-top: 15px;
    }
}

/* TRANSICIÓ ENTRE PÀGINES */

.page-transition {
    position: fixed;
    inset: 0;
    z-index: 99999;

    background: #10213b;

    opacity: 0;
    visibility: hidden;

    display: flex;
    align-items: center;
    justify-content: center;

    transition:
        opacity .55s ease,
        visibility .55s ease;
}

.page-transition.active {
    opacity: 1;
    visibility: visible;
}

.page-transition-content {
    color: white;
    text-align: center;
    opacity: 0;
    transform: translateY(15px);
    transition: all .4s ease .15s;
}

.page-transition.active .page-transition-content {
    opacity: 1;
    transform: translateY(0);
}

.transition-loader {
    width: 42px;
    height: 42px;
    border: 3px solid rgba(255,255,255,.2);
    border-top-color: white;
    border-radius: 50%;
    margin: 0 auto 20px;
    animation: spin .8s linear infinite;
}

.page-transition-content p {
    font-size: 13px;
    letter-spacing: 1px;
    font-weight: 600;
}

@keyframes spin {
    to {
        transform: rotate(360deg);
    }
}

/* SORTIDA DEL QUADRE */

.home-card.leaving {
    animation: cardLeaving .65s cubic-bezier(.65,0,.35,1) forwards;
}

@keyframes cardLeaving {
    to {
        opacity: 0;
        transform: scale(1.035);
        filter: blur(5px);
    }
}

@media(prefers-reduced-motion: reduce) {
    .page-transition,
    .page-transition-content {
        transition: none;
    }

    .home-card.leaving {
        animation: none;
    }

    .transition-loader {
        animation: none;
    }
}
</style>
</head>

<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<main class="home-wrapper">

    <section class="home-card">

        <div class="home-label">
            Aula Magna · Tarragona
        </div>

        <h1 id="heroTitle" aria-label="El teu futur professional comença aquí">
            <span id="typeLine1"></span>
            <span class="typing-cursor" id="typingCursor"></span>
            <br>
            <span id="typeLine2"></span>
            <a href="/ofertes">
                <span class="accent" id="typeAccent"></span>
            </a>
        </h1>

        <p class="home-description" id="heroDesc">
            Benvingut/da a la Borsa de Treball de l'Aula Magna.
            Descobreix noves oportunitats professionals, connecta
            amb empreses i troba l'oportunitat que estàs buscant.
        </p>

        <a href="ofertes" class="home-button" id="enterButton">
            Anar a les ofertes
            <svg viewBox="0 0 24 24" fill="none"
                stroke="currentColor"
                stroke-width="2"
                stroke-linecap="round"
                stroke-linejoin="round">
                <path d="M5 12h14"/>
                <path d="m12 5 7 7-7 7"/>
            </svg>
        </a>

        <div class="home-divider"></div>

        <div class="home-features">

            <!-- OFERTES -->

            <div class="home-feature">

                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round">

                        <circle cx="11" cy="11" r="7"/>
                        <path d="m16 16 4 4"/>

                    </svg>
                </div>

                <div>
                    <div class="feature-title">
                        Ofertes laborals
                    </div>

                    <div class="feature-text">
                        Descobreix oportunitats
                    </div>
                </div>

            </div>

            <!-- EMPRESES -->

            <div class="home-feature">

                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round">

                        <circle cx="9" cy="8" r="3"/>
                        <path d="M3 20v-2a6 6 0 0 1 12 0v2"/>
                        <path d="M16 5a3 3 0 0 1 0 6"/>
                        <path d="M18 14a5 5 0 0 1 3 4v2"/>

                    </svg>
                </div>

                <div>
                    <div class="feature-title">
                        Empreses
                    </div>

                    <div class="feature-text">
                        Connecta amb professionals
                    </div>
                </div>

            </div>

            <!-- CREIXEMENT -->

            <div class="home-feature">

                <div class="feature-icon">
                    <svg viewBox="0 0 24 24" fill="none"
                         stroke="currentColor"
                         stroke-width="1.8"
                         stroke-linecap="round"
                         stroke-linejoin="round">

                        <path d="M3 17l6-6 4 4 8-9"/>
                        <path d="M15 6h6v6"/>

                    </svg>
                </div>

                <div>
                    <div class="feature-title">
                        Creixement
                    </div>

                    <div class="feature-text">
                        Impulsa el teu futur
                    </div>
                </div>

            </div>

        </div>

        <div class="home-bottom">
            NOVES OPORTUNITATS · NOVES POSSIBILITATS
        </div>

    </section>

</main>
<div class="page-transition" id="pageTransition">
    <div class="page-transition-content">
        <div class="transition-loader"></div>
        <p>Carregant les ofertes...</p>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function() {

    // 1. EFECTE D'ESCRIPTURA AL TITULAR I DESCRIPCIÓ
    const line1El = document.getElementById('typeLine1');
    const line2El = document.getElementById('typeLine2');
    const accentEl = document.getElementById('typeAccent');
    const cursor = document.getElementById('typingCursor');
    const descEl = document.getElementById('heroDesc');

    const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const segments = [
        { el: line1El, text: 'El teu futur professional' },
        { el: line2El, text: 'comença ' },
        { el: accentEl, text: 'aquí.' }
    ];

    const descText = descEl ? descEl.textContent.replace(/\s+/g, ' ').trim() : '';

    if (prefersReducedMotion) {
        segments.forEach(seg => { if (seg.el) seg.el.textContent = seg.text; });
        if (cursor) cursor.classList.add('hidden');
    } else {
        // Reservem l'alçada real de la descripció abans de buidar-la perquè res no salti
        let descSpan = null;
        if (descEl) {
            descEl.style.minHeight = descEl.offsetHeight + 'px';
            descEl.textContent = '';
            descSpan = document.createElement('span');
            descEl.appendChild(descSpan);
        }

        function moveCursorAfter(targetEl, small) {
            if (!cursor || !targetEl || !targetEl.parentNode) return;
            cursor.classList.toggle('cursor-sm', Boolean(small));
            targetEl.parentNode.insertBefore(cursor, targetEl.nextSibling);
        }

        function typeSegment(segIndex, charIndex) {
            if (segIndex >= segments.length) {
                // Quan acaba el titular, movem el cursor a la descripció i l'escrivim més pausadament
                if (descSpan) {
                    setTimeout(() => {
                        moveCursorAfter(descSpan, true);
                        typeDescription(0);
                    }, 260);
                } else if (cursor) {
                    setTimeout(() => cursor.classList.add('hidden'), 400);
                }
                return;
            }

            const current = segments[segIndex];
            moveCursorAfter(current.el, false);

            if (charIndex < current.text.length) {
                current.el.textContent += current.text.charAt(charIndex);
                const delay = 42 + Math.random() * 25;
                setTimeout(() => typeSegment(segIndex, charIndex + 1), delay);
            } else {
                const pause = segIndex === 0 ? 220 : 0;
                setTimeout(() => typeSegment(segIndex + 1, 0), pause);
            }
        }

        function typeDescription(idx) {
            if (idx < descText.length) {
                descSpan.textContent += descText.charAt(idx);
                const char = descText.charAt(idx);
                // Pausa lleugerament més llarga després d'un punt o coma
                const baseDelay = (char === '.' || char === ',') ? 140 : 24;
                const delay = baseDelay + Math.random() * 14;
                setTimeout(() => typeDescription(idx + 1), delay);
            } else {
                descEl.style.minHeight = '';
                if (cursor) {
                    setTimeout(() => cursor.classList.add('hidden'), 500);
                }
            }
        }

        setTimeout(() => typeSegment(0, 0), 220);
    }

    // 2. TRANSICIÓ DE SORTIDA DEL BOTÓ
    const button = document.getElementById('enterButton');
    const transition = document.getElementById('pageTransition');
    const card = document.querySelector('.home-card');

    if (!button || !transition || !card) return;

    button.addEventListener('click', function(e) {

        if (
            e.button !== 0 ||
            e.ctrlKey ||
            e.metaKey ||
            e.shiftKey ||
            e.altKey ||
            button.target === '_blank'
        ) {
            return;
        }

        e.preventDefault();

        const destination = button.href;

        button.style.pointerEvents = 'none';

        card.classList.add('leaving');
        transition.classList.add('active');

        setTimeout(function() {
            window.location.href = destination;
        }, 650);

    });

});
</script>
</body>
</html>