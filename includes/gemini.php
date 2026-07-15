<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

// ─── Local fallback insights ───────────────────────────────────────────────
function local_insights(array $prediction): array
{
    $label      = (string)($prediction['predicted']  ?? 'unknown');
    $confidence = (int)round(($prediction['probability'] ?? 0) * 100);
    $normality  = (string)($prediction['normality']  ?? 'uncertain');
    $abnormal   = $normality === 'abnormal';
    $uncertain  = $normality === 'uncertain';

    return [
        'source'      => 'local',
        'headline'    => $abnormal  ? 'Abnormal heart-sound pattern detected'
                       : ($uncertain ? 'Low-confidence recording — consider repeating'
                                     : 'Normal heart-sound pattern likely'),
        'summary'     => $abnormal
            ? "The AI classified this recording as «{$label}» with {$confidence}% confidence. "
              . "This pattern may indicate a cardiovascular abnormality. Please share this result with a clinician."
            : ($uncertain
                ? "The model predicted normal but only at {$confidence}% confidence. "
                  . "Environmental noise or microphone placement may have affected the result. Re-recording is recommended."
                : "The recording was classified as normal with {$confidence}% confidence. "
                  . "No obvious abnormal cardiac sound pattern was detected in this screening."),
        'suggestions' => $abnormal ? [
            'Share this recording and result with a qualified cardiologist or GP.',
            'Repeat the recording in a quiet room with stable microphone placement.',
            'Seek urgent care for chest pain, fainting, severe breathlessness, or blue lips.',
        ] : ($uncertain ? [
            'Re-record in a quiet room, pressing the microphone firmly against the chest.',
            'Try multiple auscultation points (aortic, pulmonic, tricuspid, mitral).',
            'Consult a clinician if symptoms such as palpitations or breathlessness are present.',
        ] : [
            'Keep this recording as a baseline for future comparison.',
            'Use a quiet environment and multiple auscultation sites for reliable screening.',
            'Continue routine medical checkups if you have cardiovascular risk factors.',
        ]),
        'nextSteps' => [
            'Clinical examination and appropriate diagnostic tests when medically indicated.',
            'Do not start, stop, or change any medication based solely on this AI result.',
        ],
    ];
}

// ─── Gemini insights ───────────────────────────────────────────────────────
function gemini_insights(array $prediction): array
{
    $apiKey = gemini_api_key();
    if (!$apiKey || !function_exists('curl_init')) {
        return local_insights($prediction);
    }

    $model = env_value('GEMINI_MODEL', 'gemini-2.0-flash') ?? 'gemini-2.0-flash';

    // Build class probability summary
    $classProbs = '';
    if (!empty($prediction['outputs']) && is_array($prediction['outputs'])) {
        $sorted = $prediction['outputs'];
        arsort($sorted);
        foreach ($sorted as $cls => $prob) {
            $pct        = (int)round($prob * 100);
            $classProbs .= "  - {$cls}: {$pct}%\n";
        }
    }

    $predicted    = $prediction['predicted']            ?? 'unknown';
    $confidence   = (int)round(($prediction['probability'] ?? 0) * 100);
    $normality    = $prediction['normality']            ?? 'uncertain';
    $normDesc     = $prediction['normalityDescription'] ?? '';
    $classDesc    = $prediction['predictedDescription'] ?? '';
    $latencyMs    = (int)($prediction['latencyMs']      ?? 0);

    $prompt = <<<PROMPT
You are a medical AI assistant writing patient-friendly cardiovascular screening results for a web application.

RULES (must follow exactly):
- Do NOT diagnose. Do NOT prescribe. Do NOT use alarming language.
- Use empathetic, clear, professional language at a patient level.
- Include urgent red-flag safety guidance ONLY when the normality assessment is "abnormal".
- Return ONLY valid JSON with exactly these keys: headline (string), summary (string, 2-3 sentences), suggestions (array of 3-4 strings), nextSteps (array of 2-3 strings).

SCREENING CONTEXT:
- Application: CardioSonic AI heart sound detector
- Model: ANN with transfer learning + ensemble (Experiment 1, multiclass, 74% training accuracy)
- Feature set: 340 statistical audio features (MFCC, chroma, spectral contrast, tonnetz, ZCR, RMS)
- Inference latency: {$latencyMs}ms

PREDICTION RESULTS:
- Predicted class: {$predicted}
- Class description: {$classDesc}
- Confidence: {$confidence}%
- Normality assessment: {$normality}
- Normality description: {$normDesc}

Class probability breakdown:
{$classProbs}
PROMPT;

    $url     = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key=" . rawurlencode($apiKey);
    $payload = json_encode([
        'contents' => [[
            'role'  => 'user',
            'parts' => [['text' => $prompt]],
        ]],
        'generationConfig' => [
            'temperature'      => 0.20,
            'responseMimeType' => 'application/json',
        ],
    ]);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS     => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 25,
        CURLOPT_CONNECTTIMEOUT => 8,
    ]);

    $raw    = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if (!$raw || $status < 200 || $status >= 300) {
        return local_insights($prediction);
    }

    $decoded = json_decode($raw, true);
    $text    = $decoded['candidates'][0]['content']['parts'][0]['text'] ?? null;
    if (!is_string($text)) {
        return local_insights($prediction);
    }

    $insight = json_decode($text, true);
    if (!is_array($insight)) {
        return local_insights($prediction);
    }

    $insight['source'] = 'gemini';
    return $insight;
}
