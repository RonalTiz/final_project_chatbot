<?php
use GuzzleHttp\Client;

require_once __DIR__ . '/utf8.php'; // ensure_utf8()

function openai_client(): Client {
    $cfg = require __DIR__ . '/config.php';
    if (!$cfg['openai_key']) {
        throw new RuntimeException("OPENAI_API_KEY not set");
    }
    return new Client([
        'base_uri' => $cfg['openai_base'],
        'timeout'  => 60,
        'headers'  => [
            'Authorization' => 'Bearer ' . $cfg['openai_key'],
            'Content-Type'  => 'application/json',
        ],
    ]);
}

function chunk_text(string $text, int $maxChars = 1400, int $overlap = 200): array {
    $text = trim($text);
    if ($text === '') return [];

    $chunks = [];
    $len = strlen($text);
    $start = 0;

    while ($start < $len) {
        $end = min($start + $maxChars, $len);
        $chunk = trim(substr($text, $start, $end - $start));
        if ($chunk !== '') $chunks[] = $chunk;

        if ($end === $len) break;
        $start = max(0, $end - $overlap);
    }

    return $chunks;
}

function cosine_similarity(array $a, array $b): float {
    $dot = 0.0; $na = 0.0; $nb = 0.0;
    $n = min(count($a), count($b));

    for ($i = 0; $i < $n; $i++) {
        $dot += $a[$i] * $b[$i];
        $na  += $a[$i] * $a[$i];
        $nb  += $b[$i] * $b[$i];
    }

    if ($na == 0.0 || $nb == 0.0) return 0.0;
    return $dot / (sqrt($na) * sqrt($nb));
}

function embed_many(array $inputs): array {
    $cfg = require __DIR__ . '/config.php';
    $client = openai_client();

    // sanitize inputs to avoid encoding issues
    $clean = [];
    foreach ($inputs as $s) {
        $clean[] = ensure_utf8((string)$s);
    }

    $res = $client->post('embeddings', [
        'json' => [
            'model' => $cfg['embed_model'],
            'input' => $clean,
        ]
    ]);

    $data = json_decode($res->getBody()->getContents(), true);
    $vecs = [];
    foreach ($data['data'] as $row) {
        $vecs[] = $row['embedding'];
    }
    return $vecs;
}

/**
 * Temporary retrieval: embed query + chunks from THIS document only
 */
function retrieve_top_chunks(string $docText, string $query, int $k = 6): array {
    $docText = ensure_utf8($docText);
    $query = ensure_utf8($query);

    $chunks = chunk_text($docText);
    if (!$chunks) return [];

    // cap chunks to keep it fast for big PDFs
    $maxChunks = 150;
    if (count($chunks) > $maxChunks) {
        $chunks = array_slice($chunks, 0, $maxChunks);
    }

    $qVec = embed_many([$query])[0];
    $chunkVecs = embed_many($chunks);

    $scored = [];
    foreach ($chunks as $i => $c) {
        $scored[] = [
            'score' => cosine_similarity($qVec, $chunkVecs[$i]),
            'text'  => $c
        ];
    }

    usort($scored, fn($a, $b) => $b['score'] <=> $a['score']);
    return array_slice($scored, 0, $k);
}

/**
 * Robust extractor for Responses API output text.
 * (Fixes cases where output_text is missing and text is nested in output[].content[].text)
 */
function extract_responses_text(array $out): string {
    $text = '';

    if (isset($out['output_text']) && is_string($out['output_text'])) {
        $text = $out['output_text'];
    } elseif (isset($out['output']) && is_array($out['output'])) {
        foreach ($out['output'] as $item) {
            if (!isset($item['content']) || !is_array($item['content'])) continue;
            foreach ($item['content'] as $c) {
                if (($c['type'] ?? '') === 'output_text' && isset($c['text'])) {
                    $text .= (string)$c['text'];
                }
            }
        }
    }

    return trim(ensure_utf8($text));
}

/**
 * Main generation: gives usability suggestions for tech-confident users
 */
function generate_usability_suggestions(string $docText, string $userAsk, array $history = []): array {
    $cfg = require __DIR__ . '/config.php';
    $client = openai_client();

    $docText = ensure_utf8($docText);
    $userAsk = ensure_utf8($userAsk);

    // Retrieval grounded in relevant doc snippets
    $top = retrieve_top_chunks($docText, $userAsk, 6);

    $context = "";
    foreach ($top as $idx => $item) {
        $context .= "SNIPPET " . ($idx + 1) . " (score " . round($item['score'], 3) . "):\n";
        $context .= $item['text'] . "\n\n---\n\n";
    }

    // Strong JSON-only instruction
    $system = <<<SYS
You are a UX/usability reviewer.
Audience: people with HIGH confidence using technology (Fee Personality),
people with Higher communication literacy/education/culture relative to peers,
High access to reliable technology.

Goal: improve usability, clarity, navigation, and efficiency.

IMPORTANT OUTPUT RULES:
- Respond ONLY with valid JSON (no markdown, no extra commentary).
- The JSON must parse successfully.
- Base claims on the provided snippets. If evidence is missing, say so.

Return JSON with:
{
  "summary": string,
  "suggestions": [
    {
      "issue": string,
      "evidence": string,
      "why_it_matters": string,
      "fix": string,
      "priority": "High" | "Med" | "Low"
    }
  ]
}
SYS;

    $prompt = "USER REQUEST:\n{$userAsk}\n\nDOCUMENT SNIPPETS:\n{$context}";

    $input = [
        ['role' => 'system', 'content' => $system],
        ['role' => 'user', 'content' => $prompt],
    ];

    // Optional: include last few messages (kept small)
    foreach (array_slice($history, -6) as $m) {
        if (!isset($m['role'], $m['content'])) continue;
        $input[] = [
            'role' => $m['role'],
            'content' => ensure_utf8((string)$m['content']),
        ];
    }

    $res = $client->post('responses', [
        'json' => [
            'model' => $cfg['chat_model'],
            'input' => $input,
            'temperature' => 0.4,
        ]
    ]);

    $out = json_decode($res->getBody()->getContents(), true);

    // ✅ FIX: robust extraction
    $text = extract_responses_text($out);

    // Parse JSON result
    $json = json_decode($text, true);
    if (!is_array($json)) {
        $json = [
            'summary' => 'Model did not return JSON. Showing raw output.',
            'suggestions' => [],
            'raw' => $text,
        ];
    }

    return ['result' => $json, 'top_snippets' => $top];
}
