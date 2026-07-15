/* ╔═══════════════════════════════════════════════════════╗
   ║  CardioSonic — Frontend Application Logic             ║
   ║  Exp 1: ANN Multiclass (transfer learning + ensemble) ║
   ╚═══════════════════════════════════════════════════════╝ */

'use strict';

// ─── DOM References ──────────────────────────────────────
const $  = (id) => document.getElementById(id);
const audioInput      = $('audioInput');
const pickBtn         = $('pickBtn');
const uploadForm      = $('uploadForm');
const dropzone        = $('dropzone');
const filePreview     = $('filePreview');
const fName           = $('fName');
const fSize           = $('fSize');
const audioEl         = $('audioEl');
const waveViz         = $('waveViz');
const analyzeBtn      = $('analyzeBtn');
const clearFile       = $('clearFile');
const processingPanel = $('processingPanel');
const procTitle       = $('procTitle');
const procSub         = $('procSub');
const pipelineList    = $('pipelineList');
const errorBox        = $('errorBox');
const errorMsg        = $('errorMsg');
const results         = $('results');

// Results refs
const confPct        = $('confPct');
const ringArc        = $('ringArc');
const predLabel      = $('predLabel');
const predClassDesc  = $('predClassDesc');
const normalityChip  = $('normalityChip');
const probBars       = $('probBars');
const insightCard    = $('insightCard');
const insightBadge   = $('insightBadge');
const insightHeadline= $('insightHeadline');
const insightSummary = $('insightSummary');
const insightSugs    = $('insightSuggestions');
const insightNext    = $('insightNextSteps');
const resultDisclaimer = $('resultDisclaimer');
const resetBtn       = $('resetBtn');

// Metric counters
const metricEls = document.querySelectorAll('.metric-num[data-count]');

// ─── Constants ───────────────────────────────────────────
const RING_CIRCUMFERENCE = 364.4;   // 2π × 58
const WAVE_BARS          = 64;

const CLASS_COLORS = {
  normal:     'is-top',
  murmur:     'is-mid',
  extrastole: 'is-mid',
  extrahls:   'is-mid',
  artifact:   'is-low',
};

const NORMALITY_LABELS = {
  normal:   'Normal — no obvious abnormality',
  abnormal: 'Abnormal — clinical review recommended',
  uncertain:'Uncertain — consider re-recording',
};

// Pipeline labels shown while processing
const PIPELINE_MSGS = [
  'Validating audio format…',
  'Resampling to 22 050 Hz mono…',
  'Extracting 340 acoustic features…',
  'Running ANN inference…',
  'Generating Gemini insights…',
];

// ─── State ───────────────────────────────────────────────
let stageTimer   = null;
let currentStage = 0;
let analyzeCtrl  = null;  // AbortController

// ─── Metric counter animation ─────────────────────────────
function animateCounters() {
  metricEls.forEach((el) => {
    const target   = parseInt(el.dataset.count, 10);
    const duration = 1600;
    const start    = performance.now();

    const tick = (now) => {
      const elapsed  = now - start;
      const progress = Math.min(elapsed / duration, 1);
      const eased    = 1 - Math.pow(1 - progress, 3);
      el.textContent = Math.round(eased * target);
      if (progress < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
}

// ─── Drag-and-drop handling ───────────────────────────────
function initDropzone() {
  dropzone.addEventListener('click', (e) => {
    if (e.target === pickBtn || e.target.closest('#pickBtn')) return;
    audioInput.click();
  });
  dropzone.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); audioInput.click(); }
  });
  pickBtn.addEventListener('click', (e) => {
    e.stopPropagation();
    audioInput.click();
  });

  ['dragenter', 'dragover'].forEach((evt) => {
    dropzone.addEventListener(evt, (e) => {
      e.preventDefault();
      dropzone.classList.add('drag-over');
    });
  });
  ['dragleave', 'dragend', 'drop'].forEach((evt) => {
    dropzone.addEventListener(evt, () => dropzone.classList.remove('drag-over'));
  });
  dropzone.addEventListener('drop', (e) => {
    e.preventDefault();
    const file = e.dataTransfer?.files?.[0];
    if (file) handleFile(file);
  });

  audioInput.addEventListener('change', () => {
    if (audioInput.files?.[0]) handleFile(audioInput.files[0]);
  });
}

// ─── File selection ───────────────────────────────────────
function handleFile(file) {
  fName.textContent = file.name;
  fSize.textContent = formatBytes(file.size);

  const objectUrl = URL.createObjectURL(file);
  audioEl.src     = objectUrl;

  dropzone.classList.add('hidden');
  filePreview.classList.remove('hidden');
  hideError();
  hideResults();

  renderWaveform(file).catch(() => {
    waveViz.innerHTML = '<span style="color:var(--tx-3);font-size:12px;">Waveform preview unavailable</span>';
  });
}

// ─── Waveform from Web Audio API ──────────────────────────
async function renderWaveform(file) {
  const ctx    = new AudioContext();
  const buf    = await file.arrayBuffer();
  const decoded = await ctx.decodeAudioData(buf);
  await ctx.close();

  const data   = decoded.getChannelData(0);
  const step   = Math.ceil(data.length / WAVE_BARS);
  const amps   = [];

  for (let i = 0; i < WAVE_BARS; i++) {
    let rms = 0;
    for (let j = 0; j < step; j++) {
      const s = data[i * step + j] || 0;
      rms += s * s;
    }
    amps.push(Math.sqrt(rms / step));
  }

  const maxAmp = Math.max(...amps, 0.0001);
  waveViz.innerHTML = amps.map((a, i) => {
    const pct   = Math.max(6, (a / maxAmp) * 100);
    const delay = i * 8;
    return `<span class="wave-bar" style="height:${pct}%;animation-delay:${delay}ms"></span>`;
  }).join('');
}

// ─── Pipeline stage animation ─────────────────────────────
function startPipelineAnimation() {
  currentStage = 0;
  const steps  = pipelineList.querySelectorAll('.pipe-step');
  steps.forEach((s) => s.classList.remove('active', 'done'));

  const advance = () => {
    if (currentStage > 0 && steps[currentStage - 1]) {
      steps[currentStage - 1].classList.replace('active', 'done');
    }
    if (currentStage < steps.length) {
      steps[currentStage].classList.add('active');
      procTitle.textContent = PIPELINE_MSGS[currentStage] ?? 'Processing…';
      procSub.textContent   = `Step ${currentStage + 1} of ${steps.length}`;
      currentStage++;
      stageTimer = setTimeout(advance, 1400);
    }
  };
  advance();
}

function stopPipelineAnimation() {
  clearTimeout(stageTimer);
  stageTimer = null;
  pipelineList.querySelectorAll('.pipe-step').forEach((s) => {
    s.classList.remove('active');
    s.classList.add('done');
  });
  procTitle.textContent = 'Analysis complete';
  procSub.textContent   = '';
}

// ─── Confidence ring animation ────────────────────────────
function animateRing(targetPct, normality) {
  // Update ring colour based on normality
  const ringEl = ringArc;
  const colour = normality === 'normal'   ? 'var(--teal)'
               : normality === 'abnormal' ? 'var(--coral)'
                                          : 'var(--amber)';
  ringEl.style.stroke = colour;
  ringEl.style.filter = normality === 'normal'
    ? 'drop-shadow(0 0 8px rgba(0,201,167,0.4))'
    : normality === 'abnormal'
    ? 'drop-shadow(0 0 8px rgba(255,107,107,0.4))'
    : 'drop-shadow(0 0 8px rgba(245,158,11,0.4))';

  let current  = 0;
  const dur    = 1600;
  const start  = performance.now();

  const tick = (now) => {
    const elapsed  = now - start;
    const progress = Math.min(elapsed / dur, 1);
    const eased    = 1 - Math.pow(1 - progress, 3);  // ease-out cubic
    current        = eased * targetPct;

    ringEl.style.strokeDashoffset = RING_CIRCUMFERENCE * (1 - current / 100);
    confPct.textContent           = Math.round(current) + '%';

    if (progress < 1) requestAnimationFrame(tick);
  };
  requestAnimationFrame(tick);
}

// ─── Probability bars ─────────────────────────────────────
function renderProbBars(outputs) {
  const sorted = Object.entries(outputs).sort(([, a], [, b]) => b - a);
  probBars.innerHTML = '';

  sorted.forEach(([label, prob], idx) => {
    const pct      = Math.round(prob * 100);
    const colorCls = idx === 0 ? 'is-top' : idx <= 2 ? 'is-mid' : 'is-low';

    const row = document.createElement('div');
    row.className = 'prob-row';
    row.setAttribute('role', 'listitem');
    row.innerHTML = `
      <div class="prob-meta">
        <span class="prob-label">${escHtml(label)}</span>
        <span class="prob-pct">${pct}%</span>
      </div>
      <div class="prob-track" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100" aria-label="${escHtml(label)} probability">
        <div class="prob-fill ${colorCls}" data-width="${Math.max(2, pct)}%"></div>
      </div>
    `;
    probBars.appendChild(row);
  });

  // Trigger bar animations after a frame so transitions fire
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      probBars.querySelectorAll('.prob-fill').forEach((el, i) => {
        setTimeout(() => { el.style.width = el.dataset.width; }, i * 80);
      });
    });
  });
}

// ─── Typewriter reveal ────────────────────────────────────
function typewrite(element, text, msPerChar = 18) {
  element.textContent = '';
  let i = 0;
  const type = () => {
    if (i < text.length) {
      element.textContent += text[i++];
      setTimeout(type, msPerChar);
    }
  };
  type();
}

// ─── Render results ───────────────────────────────────────
function renderResults(payload) {
  const pred    = payload.prediction;
  const insight = payload.insight;

  // Confidence ring
  const pct = Math.round((pred.probability ?? 0) * 100);
  animateRing(pct, pred.normality);

  // Prediction label
  predLabel.textContent    = pred.predicted ?? '—';
  predClassDesc.textContent = pred.predictedDescription ?? '';

  // Normality chip
  const norm = pred.normality ?? 'uncertain';
  normalityChip.textContent = NORMALITY_LABELS[norm] ?? norm;
  normalityChip.className   = `normality-chip ${norm}`;

  // Probability bars
  if (pred.outputs && Object.keys(pred.outputs).length) {
    renderProbBars(pred.outputs);
  }

  // Insight card
  const isGemini = insight?.source === 'gemini';
  insightBadge.className   = `insight-source-badge ${isGemini ? 'gemini-badge' : 'local-badge'}`;
  insightBadge.textContent = isGemini ? '✦ Gemini AI Insights' : '⚕ Local Screening Insights';

  insightHeadline.textContent = insight?.headline ?? '';
  typewrite(insightSummary, insight?.summary ?? '');

  renderList(insightSugs,  insight?.suggestions ?? []);
  renderList(insightNext,  insight?.nextSteps   ?? []);

  resultDisclaimer.textContent = pred.disclaimer ?? '';

  // Show results
  results.classList.remove('hidden');
  setTimeout(() => insightCard.classList.remove('hidden'), 350);
  results.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function renderList(ulEl, items) {
  ulEl.innerHTML = items
    .filter(Boolean)
    .map((t) => `<li>${escHtml(String(t))}</li>`)
    .join('');
}

// ─── Analyze ──────────────────────────────────────────────
async function analyzeFile() {
  const file = audioInput.files?.[0];
  if (!file) { showError('Please select an audio file first.'); return; }

  // UI → loading state
  analyzeBtn.disabled   = true;
  filePreview.classList.add('hidden');
  processingPanel.classList.remove('hidden');
  hideError();
  hideResults();
  startPipelineAnimation();

  analyzeCtrl = new AbortController();

  try {
    const form = new FormData();
    form.append('audio', file);

    const res  = await fetch('process.php', {
      method: 'POST',
      body:   form,
      signal: analyzeCtrl.signal,
    });
    const data = await res.json();

    if (!res.ok) throw new Error(data.error ?? `Server error ${res.status}`);

    stopPipelineAnimation();
    // Brief pause so user sees "complete" state
    await delay(500);
    processingPanel.classList.add('hidden');
    renderResults(data);

  } catch (err) {
    if (err.name === 'AbortError') return;
    stopPipelineAnimation();
    processingPanel.classList.add('hidden');
    filePreview.classList.remove('hidden');
    showError(err.message ?? 'An unexpected error occurred. Please try again.');
  } finally {
    analyzeBtn.disabled = false;
    analyzeCtrl = null;
  }
}

// ─── Reset ────────────────────────────────────────────────
function resetAll() {
  audioInput.value = '';
  audioEl.src      = '';
  waveViz.innerHTML = '';
  fName.textContent = '';
  fSize.textContent = '';

  filePreview.classList.add('hidden');
  dropzone.classList.remove('hidden');
  hideError();
  hideResults();

  probBars.innerHTML    = '';
  insightCard.classList.add('hidden');
  confPct.textContent   = '0%';
  ringArc.style.strokeDashoffset = RING_CIRCUMFERENCE;
  predLabel.textContent = '—';
}

// ─── Helpers ──────────────────────────────────────────────
function showError(msg) {
  errorMsg.textContent = msg;
  errorBox.classList.remove('hidden');
}
function hideError()   { errorBox.classList.add('hidden'); }
function hideResults() { results.classList.add('hidden'); }

function formatBytes(bytes) {
  if (bytes < 1024)       return `${bytes} B`;
  if (bytes < 1048576)    return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1048576).toFixed(2)} MB`;
}

function escHtml(str) {
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}

const delay = (ms) => new Promise((r) => setTimeout(r, ms));

// ─── Initialise ───────────────────────────────────────────
function init() {
  initDropzone();
  animateCounters();

  analyzeBtn.addEventListener('click', analyzeFile);
  clearFile.addEventListener('click', () => {
    resetAll();
  });
  resetBtn.addEventListener('click', () => {
    resetAll();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  });
}

document.addEventListener('DOMContentLoaded', init);
