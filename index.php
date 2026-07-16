<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/config.php';
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="CardioSonic uses AI and transfer learning to classify heart sounds into 5 cardiovascular categories. Upload audio for instant multiclass screening.">
    <title><?= htmlspecialchars(APP_NAME) ?> — AI Heart Sound Detector</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Outfit:wght@500;600;700;800;900&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>

<!-- ═══════════════════════════════════════════════════════
     NAVBAR
════════════════════════════════════════════════════════ -->
<header class="navbar" id="navbar">
    <div class="nav-inner">
        <a class="nav-brand" href="#home" aria-label="CardioSonic home">
            <div class="nav-logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 12h-4l-3 9L9 3l-3 9H2"/>
                </svg>
            </div>
            <span class="nav-brand-name"><?= htmlspecialchars(APP_NAME) ?></span>
        </a>

        <nav class="nav-links" aria-label="Main navigation">
            <a href="#home"    class="nav-link active" data-section="home">Home</a>
            <a href="#analyze" class="nav-link"        data-section="analyze">Analyze</a>
            <a href="#about"   class="nav-link"        data-section="about">About</a>
        </nav>

        <a href="#analyze" class="nav-cta" id="startAnalysisBtn">Start Analysis</a>
    </div>
</header>

<!-- ═══════════════════════════════════════════════════════
     HERO SECTION
════════════════════════════════════════════════════════ -->
<section class="section hero-section" id="home" aria-label="Hero">
    <div class="hero-inner">

        <!-- Left -->
        <div class="hero-left">
            <div class="hero-eyebrow">Clinical Support for Frontline Care</div>
            <h1 class="hero-title"><?= htmlspecialchars(APP_NAME) ?></h1>
            <p class="hero-subtitle">AI-Powered Heart Sound Analysis for Every Community</p>
            <p class="hero-desc">
                Upload a cardiac auscultation recording and receive an instant AI-assisted screening result in seconds.
                Built for researchers, clinicians, and students who need accessible cardiovascular sound analysis.
            </p>
            <div class="hero-actions">
                <a href="#analyze" class="btn-primary">Upload &amp; Analyze</a>
                <a href="#about"   class="btn-ghost">How It Works</a>
            </div>

            <!-- Stats row -->
            <div class="hero-stats">
                <div class="stat-item">
                    <strong class="stat-val" data-count="74">0</strong><span class="stat-sfx">%</span>
                    <span class="stat-label">Model accuracy</span>
                </div>
                <div class="stat-divider" aria-hidden="true"></div>
                <div class="stat-item">
                    <strong class="stat-val" data-count="5">0</strong>
                    <span class="stat-label">Heart sound classes</span>
                </div>
                <div class="stat-divider" aria-hidden="true"></div>
                <div class="stat-item">
                    <strong class="stat-val" data-count="340">0</strong>
                    <span class="stat-label">Audio features</span>
                </div>
            </div>
        </div>

        <!-- Right — animated ECG card -->
        <div class="hero-right" aria-hidden="true">
            <div class="ecg-card">
                <div class="ecg-card-header">
                    <span class="ecg-live-dot"></span>
                    <span class="ecg-live-label">Live ECG Monitor</span>
                    <span class="ecg-bpm">72 BPM</span>
                </div>
                <div class="ecg-viewport">
                    <svg class="ecg-svg" viewBox="0 0 700 100" preserveAspectRatio="none">
                        <defs>
                            <linearGradient id="ecgFade" x1="0%" y1="0%" x2="100%" y2="0%">
                                <stop offset="0%"   stop-color="var(--accent)" stop-opacity="0"/>
                                <stop offset="8%"   stop-color="var(--accent)" stop-opacity="1"/>
                                <stop offset="92%"  stop-color="var(--accent)" stop-opacity="1"/>
                                <stop offset="100%" stop-color="var(--accent)" stop-opacity="0"/>
                            </linearGradient>
                        </defs>
                        <g class="ecg-scroll-group">
                            <polyline class="ecg-line" fill="none"
                                stroke="url(#ecgFade)" stroke-width="2.2"
                                stroke-linecap="round" stroke-linejoin="round"
                                points="
                                    0,50 20,50 30,46 36,38 40,46 50,50 58,54 62,10 66,62 74,50 84,43 94,36 104,47 120,50 140,50
                                    150,50 160,46 166,38 170,46 180,50 188,54 192,10 196,62 204,50 214,43 224,36 234,47 250,50 270,50
                                    280,50 290,46 296,38 300,46 310,50 318,54 322,10 326,62 334,50 344,43 354,36 364,47 380,50 400,50
                                    410,50 420,46 426,38 430,46 440,50 448,54 452,10 456,62 464,50 474,43 484,36 494,47 510,50 530,50
                                    540,50 550,46 556,38 560,46 570,50 578,54 582,10 586,62 594,50 604,43 614,36 624,47 640,50 660,50
                                    670,50 680,46 686,38 690,46 700,50 708,54 712,10 716,62 724,50 734,43 744,36 754,47 770,50 790,50
                                    800,50 810,46 816,38 820,46 830,50 838,54 842,10 846,62 854,50 864,43 874,36 884,47 900,50 920,50
                                    930,50 940,46 946,38 950,46 960,50 968,54 972,10 976,62 984,50 994,43 1004,36 1014,47 1030,50 1050,50
                                    1060,50 1070,46 1076,38 1080,46 1090,50 1098,54 1102,10 1106,62 1114,50 1124,43 1134,36 1144,47 1160,50 1180,50
                                    1190,50 1200,46 1206,38 1210,46 1220,50 1228,54 1232,10 1236,62 1244,50 1254,43 1264,36 1274,47 1290,50 1310,50
                                    1320,50 1330,46 1336,38 1340,46 1350,50 1358,54 1362,10 1366,62 1374,50 1384,43 1394,36 1404,47 1420,50 1440,50
                                "/>
                        </g>
                    </svg>
                </div>
                <div class="ecg-card-footer">
                    <span>Transfer Learning &middot; Stacking Ensemble</span>
                    <span class="ecg-status-pill">Normal Sinus Rhythm</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════
     ANALYZE SECTION
════════════════════════════════════════════════════════ -->
<section class="section analyze-section" id="analyze" aria-label="Analyze heart sound">
    <div class="analyze-inner">

        <!-- LEFT — Upload panel -->
        <div class="upload-panel" id="uploadPanel">

            <!-- Tab bar -->
            <div class="tab-bar" role="tablist" aria-label="Input method">
                <button class="tab-btn active" role="tab" id="tab-upload-btn"
                        aria-controls="tab-upload-panel" aria-selected="true"
                        data-tab="upload">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                        <polyline points="17 8 12 3 7 8"/>
                        <line x1="12" y1="3" x2="12" y2="15"/>
                    </svg>
                    Upload File
                </button>
                <button class="tab-btn" role="tab" id="tab-record-btn"
                        aria-controls="tab-record-panel" aria-selected="false"
                        data-tab="record">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                        <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                        <line x1="12" y1="19" x2="12" y2="23"/>
                        <line x1="8"  y1="23" x2="16" y2="23"/>
                    </svg>
                    Record Audio
                </button>
            </div>

            <!-- ── UPLOAD TAB ── -->
            <div id="tab-upload-panel" role="tabpanel" aria-labelledby="tab-upload-btn">

                <!-- Dropzone -->
                <div id="dropzone" class="dropzone"
                     role="button" tabindex="0"
                     aria-label="Drop audio file here or click to browse">
                    <div class="dz-icon" aria-hidden="true">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/>
                            <polyline points="17 8 12 3 7 8"/>
                            <line x1="12" y1="3" x2="12" y2="15"/>
                        </svg>
                    </div>
                    <p class="dz-title">Drop audio file here</p>
                    <p class="dz-sub">or <button type="button" id="pickBtn" class="dz-pick">browse files</button></p>
                    <p class="dz-hint">WAV · MP3 · FLAC · OGG · M4A — max 25 MB</p>
                </div>

                <input id="audioInput" type="file" accept="audio/*" hidden aria-label="Select audio file">

                <!-- File info (hidden until file selected) -->
                <div id="fileInfo" class="file-info hidden">
                    <div class="file-info-row">
                        <div class="file-icon" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>
                            </svg>
                        </div>
                        <div class="file-meta">
                            <strong id="fName" class="file-name"></strong>
                            <small  id="fSize" class="file-size"></small>
                        </div>
                        <button id="clearFile" class="file-clear" type="button" aria-label="Remove file">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M18 6L6 18M6 6l12 12"/></svg>
                        </button>
                    </div>
                    <audio id="audioEl" class="audio-player" controls aria-label="Audio playback"></audio>
                </div>

            </div><!-- /tab-upload-panel -->

            <!-- ── RECORD TAB ── -->
            <div id="tab-record-panel" role="tabpanel" aria-labelledby="tab-record-btn" class="hidden">

                <!-- State 1: Ready to record -->
                <div id="recReady" class="rec-area">
                    <div class="rec-btn-outer" aria-hidden="true">
                        <div class="rec-ring rec-ring-1"></div>
                        <div class="rec-ring rec-ring-2"></div>
                    </div>
                    <button id="startRecBtn" class="rec-btn" type="button" aria-label="Start recording">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                            <path d="M12 1a3 3 0 0 0-3 3v8a3 3 0 0 0 6 0V4a3 3 0 0 0-3-3z"/>
                            <path d="M19 10v2a7 7 0 0 1-14 0v-2"/>
                            <line x1="12" y1="19" x2="12" y2="23"/>
                            <line x1="8" y1="23" x2="16" y2="23"/>
                        </svg>
                    </button>
                    <p class="rec-label">Click to start recording</p>
                    <p class="rec-hint-text">Allow microphone access when prompted</p>
                </div>

                <!-- State 2: Recording in progress -->
                <div id="recActive" class="rec-area hidden">
                    <div class="rec-status-row">
                        <span class="rec-live-badge">
                            <span class="rec-live-dot" aria-hidden="true"></span>
                            REC
                        </span>
                        <span id="recTimer" class="rec-timer" aria-live="polite" aria-label="Recording duration">0:00</span>
                    </div>
                    <div id="recWaveform" class="rec-waveform" aria-hidden="true"></div>
                    <button id="stopRecBtn" class="rec-stop-btn" type="button" aria-label="Stop recording">
                        <svg viewBox="0 0 24 24" fill="currentColor" stroke="none" aria-hidden="true">
                            <rect x="5" y="5" width="14" height="14" rx="2"/>
                        </svg>
                        Stop Recording
                    </button>
                </div>

                <!-- State 3: Recording done / preview -->
                <div id="recDone" class="rec-area hidden">
                    <div class="rec-done-badge">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" aria-hidden="true">
                            <polyline points="20 6 9 17 4 12"/>
                        </svg>
                        Recording ready
                        <span id="recDuration" class="rec-done-dur"></span>
                    </div>
                    <audio id="recAudioEl" class="audio-player" controls aria-label="Recorded audio playback"></audio>
                    <button id="reRecordBtn" class="re-record-btn" type="button">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 .49-3.96"/>
                        </svg>
                        Re-record
                    </button>
                </div>

            </div><!-- /tab-record-panel -->

            <!-- Error (shared) -->
            <div id="errorBox" class="error-box hidden" role="alert" aria-live="assertive">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>
                </svg>
                <span id="errorMsg"></span>
            </div>

            <!-- Analyze button (shared) -->
            <button id="analyzeBtn" class="analyze-btn" type="button" disabled aria-label="Analyze heart sound">
                Analyze Heartbeat
            </button>

            <!-- Processing status -->
            <div id="statusRow" class="status-row hidden" aria-live="polite">
                <span class="status-dot" aria-hidden="true"></span>
                <span id="statusText">Analyzing&hellip; Please wait</span>
            </div>

            <!-- Reset -->
            <button id="resetBtn" class="reset-btn hidden" type="button">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <polyline points="1 4 1 10 7 10"/><path d="M3.51 15a9 9 0 1 0 .49-3.96"/>
                </svg>
                Analyze another recording
            </button>
        </div>

        <!-- RIGHT — Results panel -->
        <div class="results-panel" id="resultsPanel" aria-label="Analysis results" aria-live="polite">

            <!-- Empty state -->
            <div id="emptyState" class="empty-state">
                <div class="empty-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2">
                        <path d="M22 12h-4l-3 9L9 3l-3 9H2"/>
                    </svg>
                </div>
                <p class="empty-title">No analysis yet</p>
                <p class="empty-sub">Upload a heart sound recording and click <strong>Analyze Heartbeat</strong> to see results here.</p>
            </div>

            <!-- Results (hidden until analysis complete) -->
            <div id="resultContent" class="result-content hidden">

                <!-- Detected class -->
                <div class="result-class-section">
                    <span class="result-eyebrow">Detected Class</span>
                    <h2 class="result-class-name" id="resultClassName">—</h2>
                    <div id="normalityChip" class="normality-chip"></div>
                </div>

                <!-- Confidence bar -->
                <div class="conf-section">
                    <div class="conf-header">
                        <span class="conf-label">Confidence</span>
                        <span class="conf-pct" id="confPct">0%</span>
                    </div>
                    <div class="conf-track" role="progressbar" aria-label="Confidence" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100" id="confTrack">
                        <div class="conf-fill" id="confFill"></div>
                    </div>
                    <p class="result-class-desc" id="resultClassDesc"></p>
                </div>

                <!-- Class probability breakdown -->
                <div id="probList" class="prob-list" role="list" aria-label="Class probabilities"></div>

                <!-- Timestamp + latency -->
                <div class="result-meta" id="resultMeta"></div>

                <!-- Gemini insight card -->
                <div id="insightCard" class="insight-card hidden" aria-label="AI insights">
                    <div class="insight-header">
                        <span id="insightBadge" class="insight-badge"></span>
                        <h3 id="insightHeadline" class="insight-headline"></h3>
                    </div>
                    <p id="insightSummary" class="insight-summary"></p>
                    <div class="insight-cols">
                        <div>
                            <strong class="insight-col-title">Recommendations</strong>
                            <ul id="insightSuggestions"></ul>
                        </div>
                        <div>
                            <strong class="insight-col-title">Next steps</strong>
                            <ul id="insightNextSteps"></ul>
                        </div>
                    </div>
                    <p class="insight-disclaimer" id="resultDisclaimer"></p>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- ═══════════════════════════════════════════════════════
     ABOUT SECTION — 5 Class Cards
════════════════════════════════════════════════════════ -->
<section class="section about-section" id="about" aria-label="About heart sound classes">
    <div class="about-inner">
        <div class="about-header">
            <span class="about-eyebrow">Result Classes</span>
            <h2 class="about-title">The 5 Heartbeat Classes</h2>
            <p class="about-desc">Our stacking ensemble model classifies heart sounds into five distinct categories using statistical acoustic features and deep YAMNet audio embeddings.</p>
        </div>

        <div class="class-cards" role="list">
            <article class="class-card class-normal" role="listitem">
                <div class="class-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 12h-4l-3 9L9 3l-3 9H2"/></svg>
                </div>
                <h3 class="class-card-name">Normal</h3>
                <p class="class-card-desc">The heartbeat sounds regular with no detected abnormalities.</p>
                <p class="class-card-action"><strong>Action:</strong> Routine review.</p>
            </article>

            <article class="class-card class-murmur" role="listitem">
                <div class="class-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M2.5 8.5s4-3 9.5-3 9.5 3 9.5 3-4 3-9.5 3-9.5-3-9.5-3z"/><circle cx="12" cy="8.5" r="1.5"/></svg>
                </div>
                <h3 class="class-card-name">Murmur</h3>
                <p class="class-card-desc">An unusual sound detected that may indicate a heart murmur.</p>
                <p class="class-card-action"><strong>Action:</strong> Consult a doctor.</p>
            </article>

            <article class="class-card class-extrastole" role="listitem">
                <div class="class-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polygon points="13 2 3 14 12 14 11 22 21 10 12 10 13 2"/></svg>
                </div>
                <h3 class="class-card-name">Extrasystole</h3>
                <p class="class-card-desc">An extra heartbeat pattern was detected in the recording.</p>
                <p class="class-card-action"><strong>Action:</strong> Physician review recommended.</p>
            </article>

            <article class="class-card class-artifact" role="listitem">
                <div class="class-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/></svg>
                </div>
                <h3 class="class-card-name">Artifact</h3>
                <p class="class-card-desc">The recording may contain noise or interference.</p>
                <p class="class-card-action"><strong>Action:</strong> Re-record in a quieter place.</p>
            </article>

            <article class="class-card class-extrahls" role="listitem">
                <div class="class-card-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/></svg>
                </div>
                <h3 class="class-card-name">Extrahls</h3>
                <p class="class-card-desc">An additional sound was detected in the heartbeat (S3/S4 gallop).</p>
                <p class="class-card-action"><strong>Action:</strong> Further evaluation advised.</p>
            </article>
        </div>

        <!-- Model info -->
        <div class="model-info-bar">
            <div class="mib-item">
                <span class="mib-label">Model</span>
                <span class="mib-val">Stacking (XGBoost x 2 &rarr; LR)</span>
            </div>
            <div class="mib-item">
                <span class="mib-label">Accuracy</span>
                <span class="mib-val">74.77% CV</span>
            </div>
            <div class="mib-item">
                <span class="mib-label">Features</span>
                <span class="mib-val">Dual-branch (340-stat + 1024-YAMNet)</span>
            </div>
            <div class="mib-item">
                <span class="mib-label">AI Insights</span>
                <span class="mib-val">Google Gemini 2.0 Flash</span>
            </div>
        </div>
    </div>
</section>

<!-- Footer -->
<footer class="site-footer">
    <div class="footer-inner">
        <div class="footer-brand">
            <div class="nav-logo" aria-hidden="true">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M22 12h-4l-3 9L9 3l-3 9H2"/>
                </svg>
            </div>
            <span><?= htmlspecialchars(APP_NAME) ?></span>
        </div>
        <p class="footer-disclaimer">Research screening tool only — not a medical device or clinical diagnosis. Always consult a qualified clinician.</p>
        <p class="footer-copy">&copy; <?= date('Y') ?> <?= htmlspecialchars(APP_NAME) ?>. MIT License.</p>
    </div>
</footer>

<script src="assets/js/app.js"></script>
</body>
</html>
