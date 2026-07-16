'use strict';

// ─── DOM ─────────────────────────────────────────────────────
const $ = (id) => document.getElementById(id);

// Upload tab
const audioInput     = $('audioInput');
const pickBtn        = $('pickBtn');
const dropzone       = $('dropzone');
const fileInfo       = $('fileInfo');
const fName          = $('fName');
const fSize          = $('fSize');
const audioEl        = $('audioEl');
const clearFile      = $('clearFile');

// Record tab
const startRecBtn    = $('startRecBtn');
const stopRecBtn     = $('stopRecBtn');
const reRecordBtn    = $('reRecordBtn');
const recReady       = $('recReady');
const recActive      = $('recActive');
const recDone        = $('recDone');
const recTimer       = $('recTimer');
const recWaveform    = $('recWaveform');
const recAudioEl     = $('recAudioEl');
const recDuration    = $('recDuration');

// Tabs
const tabBtns        = document.querySelectorAll('.tab-btn');
const tabUploadPanel = $('tab-upload-panel');
const tabRecordPanel = $('tab-record-panel');

// Shared
const analyzeBtn     = $('analyzeBtn');
const statusRow      = $('statusRow');
const statusText     = $('statusText');
const resetBtn       = $('resetBtn');
const errorBox       = $('errorBox');
const errorMsg       = $('errorMsg');

// Results
const emptyState     = $('emptyState');
const resultContent  = $('resultContent');
const resultClassName= $('resultClassName');
const normalityChip  = $('normalityChip');
const confPct        = $('confPct');
const confFill       = $('confFill');
const confTrack      = $('confTrack');
const resultClassDesc= $('resultClassDesc');
const probList       = $('probList');
const resultMeta     = $('resultMeta');
const insightCard    = $('insightCard');
const insightBadge   = $('insightBadge');
const insightHeadline= $('insightHeadline');
const insightSummary = $('insightSummary');
const insightSugs    = $('insightSuggestions');
const insightNext    = $('insightNextSteps');
const resultDisclaimer=$('resultDisclaimer');

// Nav
const navbar         = $('navbar');
const navLinks       = document.querySelectorAll('.nav-link');
const statVals       = document.querySelectorAll('.stat-val[data-count]');

// ─── State ────────────────────────────────────────────────────
let currentFile       = null;   // File from upload OR recording
let activeTab         = 'upload';

// Recording state
let mediaRecorder     = null;
let recordedChunks    = [];
let recordingStream   = null;
let audioCtx          = null;
let analyserNode      = null;
let animFrame         = null;
let timerInterval     = null;
let recStartTime      = 0;
let waveformBars      = [];

const NORMALITY_LABELS = {
  normal:   'Normal — no obvious abnormality',
  abnormal: 'Abnormal — clinical review recommended',
  uncertain:'Uncertain — consider re-recording',
};

// ═══════════════════════════════════════════════════════════════
// NAVBAR + SCROLL + NAV ACTIVE
// ═══════════════════════════════════════════════════════════════
window.addEventListener('scroll', () => {
  navbar.classList.toggle('scrolled', window.scrollY > 20);
}, { passive:true });

const sections = ['home','analyze','about'].map((id) => ({
  id, el: document.getElementById(id),
}));

const sectionObserver = new IntersectionObserver((entries) => {
  entries.forEach(({ target, isIntersecting }) => {
    if (!isIntersecting) return;
    navLinks.forEach((a) => {
      a.classList.toggle('active', a.dataset.section === target.id);
    });
  });
}, { threshold:0.35, rootMargin:`-68px 0px 0px 0px` });

sections.forEach(({ el }) => { if (el) sectionObserver.observe(el); });

document.querySelectorAll('a[href^="#"]').forEach((a) => {
  a.addEventListener('click', (e) => {
    const target = document.querySelector(a.getAttribute('href'));
    if (!target) return;
    e.preventDefault();
    target.scrollIntoView({ behavior:'smooth', block:'start' });
  });
});

// ═══════════════════════════════════════════════════════════════
// STAT COUNTERS
// ═══════════════════════════════════════════════════════════════
function animateCounters() {
  statVals.forEach((el) => {
    const target   = parseInt(el.dataset.count, 10);
    const duration = 1400;
    const start    = performance.now();
    const tick = (now) => {
      const p = Math.min((now - start) / duration, 1);
      el.textContent = Math.round((1 - Math.pow(1 - p, 3)) * target);
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
}
const heroSection = document.getElementById('home');
if (heroSection) {
  new IntersectionObserver((entries) => {
    if (entries[0].isIntersecting) animateCounters();
  }, { threshold:0.3 }).observe(heroSection);
}

// ═══════════════════════════════════════════════════════════════
// TAB SWITCHING
// ═══════════════════════════════════════════════════════════════
function switchTab(tab) {
  activeTab = tab;
  tabBtns.forEach((btn) => {
    const isActive = btn.dataset.tab === tab;
    btn.classList.toggle('active', isActive);
    btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
  });

  if (tab === 'upload') {
    tabUploadPanel.classList.remove('hidden');
    tabRecordPanel.classList.add('hidden');
    stopAndCleanupRecording();
  } else {
    tabUploadPanel.classList.add('hidden');
    tabRecordPanel.classList.remove('hidden');
    clearUploadState();
  }

  // Reset shared state when switching
  currentFile = null;
  analyzeBtn.disabled = true;
  hideError();
}

tabBtns.forEach((btn) => {
  btn.addEventListener('click', () => switchTab(btn.dataset.tab));
});

// ═══════════════════════════════════════════════════════════════
// UPLOAD — Drag & drop / file selection
// ═══════════════════════════════════════════════════════════════
function initDropzone() {
  dropzone.addEventListener('click', (e) => {
    if (e.target === pickBtn || e.target.closest('#pickBtn')) return;
    audioInput.click();
  });
  dropzone.addEventListener('keydown', (e) => {
    if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); audioInput.click(); }
  });
  pickBtn.addEventListener('click', (e) => { e.stopPropagation(); audioInput.click(); });

  ['dragenter','dragover'].forEach((evt) => {
    dropzone.addEventListener(evt, (e) => { e.preventDefault(); dropzone.classList.add('drag-over'); });
  });
  ['dragleave','dragend','drop'].forEach((evt) => {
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

function handleFile(file) {
  currentFile = file;
  fName.textContent = file.name;
  fSize.textContent = formatBytes(file.size);
  audioEl.src = URL.createObjectURL(file);

  dropzone.classList.add('hidden');
  fileInfo.classList.remove('hidden');
  analyzeBtn.disabled = false;
  hideError();
}

function clearUploadState() {
  if (audioInput) audioInput.value = '';
  if (audioEl)    audioEl.src = '';
  if (fName) fName.textContent = '';
  if (fSize) fSize.textContent = '';
  if (fileInfo)  fileInfo.classList.add('hidden');
  if (dropzone)  dropzone.classList.remove('hidden');
}

// ═══════════════════════════════════════════════════════════════
// RECORDING — MediaRecorder + Web Audio API
// ═══════════════════════════════════════════════════════════════
function buildWaveformBars() {
  recWaveform.innerHTML = '';
  waveformBars = [];
  for (let i = 0; i < 28; i++) {
    const bar = document.createElement('div');
    bar.className = 'rw-bar';
    bar.style.height = '4px';
    recWaveform.appendChild(bar);
    waveformBars.push(bar);
  }
}

async function startRecording() {
  hideError();

  if (!navigator.mediaDevices?.getUserMedia) {
    showError('Microphone access is not supported in this browser. Please use Chrome, Edge, or Firefox.');
    return;
  }

  try {
    recordingStream = await navigator.mediaDevices.getUserMedia({
      audio: { echoCancellation:true, noiseSuppression:true, sampleRate:44100 },
    });
  } catch (err) {
    if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
      showError('Microphone permission denied. Please allow microphone access in your browser settings.');
    } else {
      showError('Could not access microphone: ' + (err.message ?? err.name));
    }
    return;
  }

  // Web Audio for live waveform
  audioCtx    = new (window.AudioContext || window.webkitAudioContext)();
  const src   = audioCtx.createMediaStreamSource(recordingStream);
  analyserNode= audioCtx.createAnalyser();
  analyserNode.fftSize = 64;
  src.connect(analyserNode);

  // MediaRecorder
  const mimeType = getSupportedMimeType();
  mediaRecorder  = new MediaRecorder(recordingStream, mimeType ? { mimeType } : {});
  recordedChunks = [];

  mediaRecorder.ondataavailable = (e) => {
    if (e.data && e.data.size > 0) recordedChunks.push(e.data);
  };
  mediaRecorder.onstop = () => handleRecordingStop();
  mediaRecorder.start(100); // collect data every 100ms

  // UI — recording active
  recStartTime = Date.now();
  buildWaveformBars();
  showRecState('active');
  startTimer();
  drawWaveform();
}

function stopRecording() {
  if (mediaRecorder && mediaRecorder.state !== 'inactive') {
    mediaRecorder.stop();
  }
  if (recordingStream) {
    recordingStream.getTracks().forEach((t) => t.stop());
    recordingStream = null;
  }
  stopTimer();
  cancelAnimationFrame(animFrame);
  animFrame = null;

  // Flatten waveform bars
  waveformBars.forEach((bar) => { bar.style.height = '4px'; });
}


async function handleRecordingStop() {
  const elapsed  = Math.round((Date.now() - recStartTime) / 1000);
  const rawMime  = mediaRecorder?.mimeType || 'audio/webm';
  const rawBlob  = new Blob(recordedChunks, { type: rawMime });

  // Show a brief converting message
  showRecState('active');
  statusText && (statusText.textContent = '');
  const timerEl = recTimer;
  if (timerEl) timerEl.textContent = 'Converting…';

  try {
    // Convert WebM/OGG → 22050 Hz mono WAV (browser-side, no ffmpeg needed)
    const wavBlob  = await blobToWav(rawBlob, 22050);
    const filename = `recording_${Date.now()}.wav`;
    currentFile    = new File([wavBlob], filename, { type: 'audio/wav' });
    recAudioEl.src = URL.createObjectURL(wavBlob);
  } catch (convertErr) {
    // Fallback: pass the raw blob as-is and let server give a clear error
    console.warn('WAV conversion failed, using raw blob:', convertErr);
    const ext  = rawMime.includes('ogg') ? '.ogg' : rawMime.includes('mp4') ? '.mp4' : '.webm';
    const filename = `recording_${Date.now()}${ext}`;
    currentFile    = new File([rawBlob], filename, { type: rawMime });
    recAudioEl.src = URL.createObjectURL(rawBlob);
  }

  recDuration.textContent = `• ${formatDuration(elapsed)}`;
  showRecState('done');
  analyzeBtn.disabled = false;
}

/**
 * Decode any browser-supported audio blob (WebM, OGG, MP4 …) and
 * re-encode it as a 16-bit mono PCM WAV at the requested sample rate.
 * Uses only the Web Audio API — no ffmpeg or server required.
 */
async function blobToWav(blob, targetSr = 22050) {
  const arrayBuf  = await blob.arrayBuffer();
  // Decode using a temporary AudioContext at target sample rate
  const decodeCtx = new (window.AudioContext || window.webkitAudioContext)({ sampleRate: targetSr });
  let audioBuf;
  try {
    audioBuf = await decodeCtx.decodeAudioData(arrayBuf);
  } finally {
    decodeCtx.close();
  }
  return audioBufferToWavBlob(audioBuf);
}

/**
 * Encode an AudioBuffer as a 16-bit mono PCM WAV Blob.
 */
function audioBufferToWavBlob(audioBuf) {
  const sr         = audioBuf.sampleRate;
  const numCh      = 1;               // force mono
  const numSamples = audioBuf.length;
  const bps        = 2;               // bytes per sample (16-bit)

  // Mix all channels down to mono
  const pcm = new Float32Array(numSamples);
  for (let ch = 0; ch < audioBuf.numberOfChannels; ch++) {
    const chData = audioBuf.getChannelData(ch);
    for (let i = 0; i < numSamples; i++) {
      pcm[i] += chData[i] / audioBuf.numberOfChannels;
    }
  }

  const dataLen = numSamples * bps;
  const buf     = new ArrayBuffer(44 + dataLen);
  const view    = new DataView(buf);

  const ws = (off, str) => { for (let i = 0; i < str.length; i++) view.setUint8(off + i, str.charCodeAt(i)); };

  // RIFF WAV header
  ws(0,  'RIFF');
  view.setUint32(4,  36 + dataLen,          true);
  ws(8,  'WAVE');
  ws(12, 'fmt ');
  view.setUint32(16, 16,                    true);   // PCM chunk size
  view.setUint16(20, 1,                     true);   // PCM format
  view.setUint16(22, numCh,                 true);
  view.setUint32(24, sr,                    true);
  view.setUint32(28, sr * numCh * bps,      true);   // byte rate
  view.setUint16(32, numCh * bps,           true);   // block align
  view.setUint16(34, 16,                    true);   // bits/sample
  ws(36, 'data');
  view.setUint32(40, dataLen,               true);

  // Write 16-bit PCM samples
  let offset = 44;
  for (let i = 0; i < numSamples; i++) {
    const s = Math.max(-1, Math.min(1, pcm[i]));
    view.setInt16(offset, s < 0 ? s * 0x8000 : s * 0x7FFF, true);
    offset += 2;
  }

  return new Blob([buf], { type: 'audio/wav' });
}



function stopAndCleanupRecording() {
  stopRecording();
  if (audioCtx) { audioCtx.close(); audioCtx = null; }
  analyserNode = null;
  mediaRecorder = null;
  recordedChunks = [];
  showRecState('ready');
  recTimer.textContent = '0:00';
  waveformBars = [];
}

function showRecState(state) {
  recReady.classList.toggle('hidden',  state !== 'ready');
  recActive.classList.toggle('hidden', state !== 'active');
  recDone.classList.toggle('hidden',   state !== 'done');
}

// Timer
function startTimer() {
  recStartTime = Date.now();
  timerInterval = setInterval(() => {
    const s = Math.floor((Date.now() - recStartTime) / 1000);
    recTimer.textContent = formatDuration(s);

    // Auto-stop at 60 seconds
    if (s >= 60) stopRecording();
  }, 500);
}
function stopTimer() {
  clearInterval(timerInterval);
  timerInterval = null;
}

// Live waveform animation
function drawWaveform() {
  if (!analyserNode || !waveformBars.length) return;

  const data = new Uint8Array(analyserNode.frequencyBinCount);
  analyserNode.getByteFrequencyData(data);

  const bars = waveformBars.length;
  const step = Math.floor(data.length / bars);

  waveformBars.forEach((bar, i) => {
    const val    = data[i * step] || 0;
    const h      = Math.max(4, Math.round((val / 255) * 48));
    bar.style.height = h + 'px';
  });

  animFrame = requestAnimationFrame(drawWaveform);
}

// Detect best supported MIME type
function getSupportedMimeType() {
  const types = ['audio/webm;codecs=opus','audio/webm','audio/ogg;codecs=opus','audio/mp4'];
  return types.find((t) => MediaRecorder.isTypeSupported(t)) ?? '';
}

// ═══════════════════════════════════════════════════════════════
// ANALYZE
// ═══════════════════════════════════════════════════════════════
let ctrl = null;

async function analyzeFile() {
  if (!currentFile) {
    showError(activeTab === 'record'
      ? 'Please record a heartbeat first, then click Analyze.'
      : 'Please select an audio file first.');
    return;
  }

  analyzeBtn.disabled = true;
  statusRow.classList.remove('hidden');
  resetBtn.classList.add('hidden');
  hideError();

  const STEPS = [
    'Validating audio…',
    'Dual-branch resampling…',
    'Extracting features & embeddings…',
    'Running stacking ensemble…',
    'Generating Gemini insights…',
  ];
  let step = 0;
  statusText.textContent = STEPS[0];
  const ticker = setInterval(() => {
    step = (step + 1) % STEPS.length;
    statusText.textContent = STEPS[step];
  }, 1600);

  ctrl = new AbortController();

  try {
    const form = new FormData();
    form.append('audio', currentFile);

    const res  = await fetch('process.php', { method:'POST', body:form, signal:ctrl.signal });
    const data = await res.json();
    if (!res.ok) throw new Error(data.error ?? `Server error ${res.status}`);

    clearInterval(ticker);
    statusRow.classList.add('hidden');
    renderResults(data);
    resetBtn.classList.remove('hidden');

    document.getElementById('analyze').scrollIntoView({ behavior:'smooth', block:'start' });

  } catch (err) {
    clearInterval(ticker);
    statusRow.classList.add('hidden');
    analyzeBtn.disabled = false;
    if (err.name !== 'AbortError') showError(err.message ?? 'An unexpected error occurred.');
  } finally {
    ctrl = null;
  }
}

// ═══════════════════════════════════════════════════════════════
// RESULTS
// ═══════════════════════════════════════════════════════════════
function renderResults(payload) {
  const pred    = payload.prediction;
  const insight = payload.insight;

  emptyState.classList.add('hidden');
  resultContent.classList.remove('hidden');

  resultClassName.textContent = capitalise(pred.predicted ?? '—');

  const norm = pred.normality ?? 'uncertain';
  normalityChip.textContent = NORMALITY_LABELS[norm] ?? norm;
  normalityChip.className   = `normality-chip ${norm}`;

  const pct = Math.round((pred.probability ?? 0) * 100);
  animateConf(pct, norm);

  resultClassDesc.textContent = pred.predictedDescription ?? '';

  if (pred.outputs) renderProbBars(pred.outputs, pred.predicted);

  const ts = new Date().toLocaleString();
  resultMeta.textContent = `Analyzed ${ts} • ${pred.latencyMs ?? 0} ms`;

  if (insight) {
    const isGemini = insight.source === 'gemini';
    insightBadge.className   = `insight-badge ${isGemini ? 'gemini-badge':'local-badge'}`;
    insightBadge.textContent = isGemini ? '✦ Gemini AI Insights' : '⚕ Local Insights';
    insightHeadline.textContent = insight.headline ?? '';
    typewrite(insightSummary, insight.summary ?? '');
    renderList(insightSugs,  insight.suggestions ?? []);
    renderList(insightNext,  insight.nextSteps   ?? []);
    resultDisclaimer.textContent = pred.disclaimer ?? '';
    insightCard.classList.remove('hidden');
  }
}

function animateConf(targetPct, norm) {
  let cur = 0;
  const dur   = 1400;
  const start = performance.now();
  confFill.className = `conf-fill${norm === 'abnormal' ? ' is-abnormal' : norm === 'uncertain' ? ' is-uncertain' : ''}`;
  confTrack.setAttribute('aria-valuenow', targetPct);
  const tick = (now) => {
    const p = Math.min((now - start) / dur, 1);
    cur = Math.round((1 - Math.pow(1 - p, 3)) * targetPct);
    confFill.style.width = cur + '%';
    confPct.textContent  = cur + '%';
    if (p < 1) requestAnimationFrame(tick);
  };
  requestAnimationFrame(tick);
}

function renderProbBars(outputs, topClass) {
  const sorted = Object.entries(outputs).sort(([,a],[,b]) => b - a);
  probList.innerHTML = '';
  sorted.forEach(([label, prob]) => {
    const pct   = Math.round(prob * 100);
    const isTop = label === topClass;
    const row   = document.createElement('div');
    row.className = 'prob-row';
    row.setAttribute('role','listitem');
    row.innerHTML = `
      <div class="prob-row-header">
        <span class="prob-row-label">${escHtml(capitalise(label))}</span>
        <span class="prob-row-pct">${pct.toFixed(1)}%</span>
      </div>
      <div class="prob-track" role="progressbar" aria-valuenow="${pct}" aria-valuemin="0" aria-valuemax="100">
        <div class="prob-bar ${isTop ? 'is-top ' + (topClass === 'normal' ? 'is-normal':'is-abnormal') : ''}"
             data-w="${Math.max(1,pct)}%"></div>
      </div>`;
    probList.appendChild(row);
  });
  requestAnimationFrame(() => {
    requestAnimationFrame(() => {
      probList.querySelectorAll('.prob-bar').forEach((el, i) => {
        setTimeout(() => { el.style.width = el.dataset.w; }, i * 90);
      });
    });
  });
}

function typewrite(el, text, ms = 16) {
  el.textContent = '';
  let i = 0;
  const type = () => { if (i < text.length) { el.textContent += text[i++]; setTimeout(type, ms); } };
  type();
}
function renderList(ul, items) {
  ul.innerHTML = items.filter(Boolean).map((t) => `<li>${escHtml(String(t))}</li>`).join('');
}

// ═══════════════════════════════════════════════════════════════
// RESET
// ═══════════════════════════════════════════════════════════════
function resetAll() {
  currentFile = null;

  // Upload tab
  clearUploadState();
  if (audioInput) audioInput.value = '';

  // Record tab
  stopAndCleanupRecording();
  if (recAudioEl) recAudioEl.src = '';
  if (recDuration) recDuration.textContent = '';

  analyzeBtn.disabled = true;
  statusRow.classList.add('hidden');
  resetBtn.classList.add('hidden');
  hideError();
  hideResults();
  probList.innerHTML = '';
  insightCard.classList.add('hidden');
  confFill.style.width = '0%';
  confPct.textContent  = '0%';
  resultClassName.textContent = '—';
}

function hideResults() {
  resultContent.classList.add('hidden');
  emptyState.classList.remove('hidden');
}
function showError(msg) {
  errorMsg.textContent = msg;
  errorBox.classList.remove('hidden');
}
function hideError() { errorBox.classList.add('hidden'); }

// ═══════════════════════════════════════════════════════════════
// HELPERS
// ═══════════════════════════════════════════════════════════════
function formatBytes(b) {
  if (b < 1024)    return `${b} B`;
  if (b < 1048576) return `${(b/1024).toFixed(1)} KB`;
  return `${(b/1048576).toFixed(2)} MB`;
}
function formatDuration(s) {
  const m = Math.floor(s / 60);
  const r = s % 60;
  return `${m}:${String(r).padStart(2,'0')}`;
}
function escHtml(s) {
  return String(s).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
}
function capitalise(s) {
  if (!s) return s;
  return s.charAt(0).toUpperCase() + s.slice(1);
}

// ═══════════════════════════════════════════════════════════════
// INIT
// ═══════════════════════════════════════════════════════════════
function init() {
  initDropzone();

  analyzeBtn.addEventListener('click', analyzeFile);
  clearFile.addEventListener('click', () => {
    clearUploadState();
    currentFile = null;
    analyzeBtn.disabled = true;
    hideError();
  });
  resetBtn.addEventListener('click', () => {
    resetAll();
    document.getElementById('analyze').scrollIntoView({ behavior:'smooth', block:'start' });
  });

  // Record controls
  startRecBtn.addEventListener('click', startRecording);
  stopRecBtn.addEventListener('click', stopRecording);
  reRecordBtn.addEventListener('click', () => {
    stopAndCleanupRecording();
    currentFile = null;
    analyzeBtn.disabled = true;
    hideError();
  });
}

document.addEventListener('DOMContentLoaded', init);
