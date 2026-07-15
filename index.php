<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="CardioSonic uses AI and transfer learning to detect cardiovascular disease patterns from heart sound audio. Upload a recording for instant AI-powered multiclass screening.">
    <meta property="og:title" content="CardioSonic — AI Cardiovascular Heart Sound Detector">
    <meta property="og:description" content="Detect heart sound patterns — murmurs, extra sounds, extrastoles — using a trained ANN model powered by transfer learning and ensemble techniques.">
    <title><?= htmlspecialchars(APP_NAME) ?> — AI Cardiovascular Heart Sound Detector</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:ital,opsz,wght@0,14..32,300..900;1,14..32,300..900&family=Outfit:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- ── Ambient background canvas ─────────────────────── -->
<div class="bg-canvas" aria-hidden="true">
    <div class="orb orb-teal"></div>
    <div class="orb orb-purple"></div>
    <div class="orb orb-blue"></div>
    <div class="dot-grid"></div>
</div>

<div class="page-shell">

    <!-- ══════════════ LEFT COLUMN ══════════════ -->
    <aside class="left-col">

        <nav class="top-nav" role="navigation" aria-label="Site navigation">
            <a class="brand" href="#" aria-label="<?= htmlspecialchars(APP_NAME) ?> home">
                <div class="brand-logo" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M22 12h-4l-3 9L9 3l-3 9H2"/>
                    </svg>
                    <span class="logo-ping"></span>
                </div>
                <div class="brand-text">
                    <strong><?= htmlspecialchars(APP_NAME) ?></strong>
                    <small>AI Heart Sound Analysis</small>
                </div>
            </a>
            <span class="nav-badge" role="status">Research Screening</span>
        </nav>

        <div class="hero-content">
            <div class="eyebrow-chip">
                <span class="chip-dot" aria-hidden="true"></span>
                Transfer Learning &middot; Multiclass Classification
            </div>
            <h1 class="hero-title">
                Detect Heart<br>
                Sound Patterns<br>
                <span class="title-accent">with AI</span>
            </h1>
            <p class="hero-desc">
                Upload a cardiac auscultation recording. Our trained ANN model classifies heart sounds across five categories — artifact, extra heart sounds, extrastoles, murmurs, and normal — then Gemini AI delivers professional patient-grade insights.
            </p>
        </div>

        <!-- Animated ECG strip -->
        <div class="ecg-strip" aria-hidden="true" role="presentation">
            <span class="ecg-label">ECG</span>
            <div class="ecg-viewport">
                <svg class="ecg-svg" viewBox="0 0 600 80" preserveAspectRatio="xMidYMid meet">
                    <defs>
                        <linearGradient id="ecgGrad" x1="0%" y1="0%" x2="100%" y2="0%">
                            <stop offset="0%"   stop-color="#00C9A7" stop-opacity="0"/>
                            <stop offset="12%"  stop-color="#00C9A7" stop-opacity="1"/>
                            <stop offset="88%"  stop-color="#00C9A7" stop-opacity="1"/>
                            <stop offset="100%" stop-color="#00C9A7" stop-opacity="0"/>
                        </linearGradient>
                    </defs>
                    <g class="ecg-track">
                        <polyline
                            stroke="url(#ecgGrad)"
                            stroke-width="2"
                            fill="none"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                            points="
                                0,40 15,40 25,37 30,32 35,37 45,40 52,43 55,5 58,52 65,40 75,35 85,30 95,38 110,40 120,40
                                135,40 145,37 150,32 155,37 165,40 172,43 175,5 178,52 185,40 195,35 205,30 215,38 230,40 240,40
                                255,40 265,37 270,32 275,37 285,40 292,43 295,5 298,52 305,40 315,35 325,30 335,38 350,40 360,40
                                375,40 385,37 390,32 395,37 405,40 412,43 415,5 418,52 425,40 435,35 445,30 455,38 470,40 480,40
                                495,40 505,37 510,32 515,37 525,40 532,43 535,5 538,52 545,40 555,35 565,30 575,38 590,40 600,40
                                615,40 625,37 630,32 635,37 645,40 652,43 655,5 658,52 665,40 675,35 685,30 695,38 710,40 720,40
                                735,40 745,37 750,32 755,37 765,40 772,43 775,5 778,52 785,40 795,35 805,30 815,38 830,40 840,40
                                855,40 865,37 870,32 875,37 885,40 892,43 895,5 898,52 905,40 915,35 925,30 935,38 950,40 960,40
                                975,40 985,37 990,32 995,37 1005,40 1012,43 1015,5 1018,52 1025,40 1035,35 1045,30 1055,38 1070,40 1080,40
                                1095,40 1105,37 1110,32 1115,37 1125,40 1132,43 1135,5 1138,52 1145,40 1155,35 1165,30 1175,38 1190,40 1200,40
                            "
                        />
                    </g>
                </svg>
            </div>
        </div>

        <!-- Model metrics -->
        <div class="metrics-row" role="list" aria-label="Model performance metrics">
            <div class="metric-tile" role="listitem">
                <span class="metric-num" id="m1" data-count="74">0</span><span class="metric-sfx">%</span>
                <span class="metric-desc">Multiclass accuracy</span>
            </div>
            <div class="metric-tile" role="listitem">
                <span class="metric-num" id="m2" data-count="5">0</span>
                <span class="metric-desc">Sound classes</span>
            </div>
            <div class="metric-tile" role="listitem">
                <span class="metric-num" id="m3" data-count="340">0</span>
                <span class="metric-desc">Audio features</span>
            </div>
        </div>

        <!-- Clinical safety notice -->
        <div class="safety-card" role="note" aria-label="Clinical safety notice">
            <div class="safety-icon" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                </svg>
            </div>
            <div>
                <strong>Screening tool only</strong>
                <p>This is not a medical diagnosis. Always consult a qualified clinician for symptomatic or abnormal results.</p>
            </div>
        </div>

    </aside>

    <!-- ══════════════ RIGHT COLUMN ══════════════ -->
    <main class="right-col" id="main-content" role="main">

        <!-- Upload card -->
        <div id="uploadCard" class="upload-card">
            <form id="uploadForm" enctype="multipart/form-data" novalidate>
                <input id="audioInput" name="audio" type="file" accept="audio/*" hidden
                       aria-label="Select an audio file for analysis">

                <div id="dropzone"
                     class="dropzone"
                     role="button"
                     tabindex="0"
                     aria-label="Drop heart sound audio file here, or press Enter to browse"
                     aria-describedby="dropHint">
                    <div class="ring-anim" aria-hidden="true">
                        <div class="ring r1"></div>
                        <div class="ring r2"></div>
                        <div class="ring r3"></div>
                    </div>
                    <div class="drop-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 19V6l12-3v13"/>
                            <circle cx="7"  cy="19" r="2"/>
                            <circle cx="19" cy="16" r="2"/>
                        </svg>
                    </div>
                    <strong class="drop-title">Drop heart sound audio here</strong>
                    <p class="drop-sub">or <button type="button" id="pickBtn" class="pick-link">browse your files</button></p>
                    <span class="drop-hint" id="dropHint">WAV &middot; MP3 &middot; FLAC &middot; OGG &middot; M4A &mdash; max 25&nbsp;MB</span>
                </div>
            </form>

            <!-- File selected state -->
            <div id="filePreview" class="file-preview hidden">
                <div class="file-header">
                    <div class="file-icon-wrap" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M9 18V5l12-2v13"/>
                            <circle cx="6"  cy="18" r="3"/>
                            <circle cx="18" cy="16" r="3"/>
                        </svg>
                    </div>
                    <div class="file-meta">
                        <strong id="fName" class="file-name"></strong>
                        <small  id="fSize" class="file-size"></small>
                    </div>
                    <button id="clearFile" class="clear-btn" type="button" aria-label="Remove selected file">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5">
                            <path d="M18 6L6 18M6 6l12 12"/>
                        </svg>
                    </button>
                </div>

                <div id="waveViz" class="wave-viz" role="img" aria-label="Audio waveform visualization"></div>

                <audio id="audioEl" class="audio-player" controls aria-label="Audio playback"></audio>

                <button id="analyzeBtn" class="analyze-btn" type="button" aria-describedby="dropHint">
                    <svg class="btn-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                        <polygon points="5 3 19 12 5 21 5 3"/>
                    </svg>
                    <span>Analyze Heart Sound</span>
                </button>
            </div>
        </div>

        <!-- Processing panel -->
        <div id="processingPanel" class="processing-panel hidden" aria-live="polite" aria-label="Analysis in progress">
            <div class="proc-header">
                <div class="proc-rings" aria-hidden="true">
                    <div class="pr pr1"></div>
                    <div class="pr pr2"></div>
                </div>
                <div>
                    <strong id="procTitle">Analyzing heart sound&hellip;</strong>
                    <small  id="procSub">Running ML pipeline</small>
                </div>
            </div>
            <ol class="pipeline-list" id="pipelineList" aria-label="ML pipeline steps">
                <li id="pipe-0" class="pipe-step">Audio upload &amp; format validation</li>
                <li id="pipe-1" class="pipe-step">3-second mono resampling at 22 050&nbsp;Hz + peak normalization</li>
                <li id="pipe-2" class="pipe-step">340-feature statistical extraction (MFCC, chroma, spectral contrast, tonnetz, ZCR, RMS)</li>
                <li id="pipe-3" class="pipe-step">ANN multiclass inference &mdash; transfer learning + ensemble</li>
                <li id="pipe-4" class="pipe-step">Gemini AI patient insight generation</li>
            </ol>
        </div>

        <!-- Error state -->
        <div id="errorBox" class="error-box hidden" role="alert" aria-live="assertive">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="8"    x2="12"   y2="12"/>
                <line x1="12" y1="16"   x2="12.01" y2="16"/>
            </svg>
            <span id="errorMsg"></span>
        </div>

        <!-- Results -->
        <section id="results" class="results hidden" aria-label="Heart sound analysis results" aria-live="polite">

            <!-- Confidence ring + prediction label -->
            <div class="result-hero">
                <div class="conf-ring-wrap" aria-hidden="true">
                    <svg class="conf-ring-svg" viewBox="0 0 140 140">
                        <circle class="ring-bg"   cx="70" cy="70" r="58"/>
                        <circle class="ring-fill" id="ringArc" cx="70" cy="70" r="58"
                            stroke-dasharray="364.4"
                            stroke-dashoffset="364.4"
                            transform="rotate(-90 70 70)"/>
                    </svg>
                    <div class="ring-label">
                        <strong id="confPct" class="conf-pct" aria-live="polite">0%</strong>
                        <small>confidence</small>
                    </div>
                </div>

                <div class="pred-meta">
                    <span class="pred-eyebrow">Experiment 1 &middot; Multiclass ANN</span>
                    <h2 class="pred-label" id="predLabel">—</h2>
                    <p  class="pred-class-desc" id="predClassDesc"></p>
                    <div id="normalityChip" class="normality-chip" role="status"></div>
                </div>
            </div>

            <!-- Class probability bars -->
            <div class="probs-section" aria-label="Class probability breakdown">
                <header class="section-header">
                    <span>Class Probability Distribution</span>
                    <small>5-class ANN output</small>
                </header>
                <div id="probBars" class="prob-bars" role="list" aria-label="Probability bars"></div>
            </div>

            <!-- Gemini / local insight card -->
            <article id="insightCard" class="insight-card hidden" aria-label="AI insights">
                <div class="insight-source-badge" id="insightBadge" role="img"></div>
                <h3  id="insightHeadline" class="insight-headline"></h3>
                <p   id="insightSummary"  class="insight-summary"></p>
                <div class="insight-columns">
                    <div class="insight-col">
                        <strong class="col-title">Recommendations</strong>
                        <ul id="insightSuggestions"></ul>
                    </div>
                    <div class="insight-col">
                        <strong class="col-title">Next steps</strong>
                        <ul id="insightNextSteps"></ul>
                    </div>
                </div>
                <div class="insight-disclaimer">
                    <span id="resultDisclaimer"></span>
                </div>
            </article>

            <button id="resetBtn" class="reset-btn" type="button">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <polyline points="1 4 1 10 7 10"/>
                    <path d="M3.51 15a9 9 0 1 0 .49-3.96"/>
                </svg>
                Analyze another recording
            </button>
        </section>

    </main>
</div>

<script src="assets/js/app.js"></script>
</body>
</html>
