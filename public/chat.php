<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/db.php';
require_once __DIR__ . '/../src/pdf.php';
require_once __DIR__ . '/../src/rag.php';
require_once __DIR__ . '/../src/json.php';
require_once __DIR__ . '/../src/utf8.php';

session_start();
header('Content-Type: application/json');

function h($s): string {
  return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function try_decode_json(string $text): ?array {
  $text = trim($text);
  if ($text === '') return null;
  $decoded = json_decode($text, true);
  if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) return $decoded;
  return null;
}

function badge_class_for_priority(string $p): string {
  $p = strtolower(trim($p));
  return match ($p) {
    'high' => 'bg-danger',
    'med', 'medium' => 'bg-warning text-dark',
    'low' => 'bg-secondary',
    default => 'bg-info text-dark',
  };
}

function border_class_for_priority(string $p): string {
  $p = strtolower(trim($p));
  return match ($p) {
    'high' => 'border-priority-high',
    'med', 'medium' => 'border-priority-med',
    'low' => 'border-priority-low',
    default => 'border-priority-unknown',
  };
}

function unique_id(string $prefix = 'c'): string {
  try {
    return $prefix . '_' . bin2hex(random_bytes(6));
  } catch (Throwable $e) {
    return $prefix . '_' . uniqid();
  }
}

function render_message_html(string $role, string $content, string $createdAt): string {
  $roleSafe = h($role);
  $timeSafe = h($createdAt);

  $json = ($role === 'assistant') ? try_decode_json($content) : null;

  ob_start();
  ?>
  <div class="mb-4">
    <div class="d-flex justify-content-between align-items-center mb-1">
      <div class="small text-muted">
        <strong><?= $roleSafe ?></strong>
        <span class="ms-2"><?= $timeSafe ?></span>
      </div>
    </div>

    <?php if ($role === 'assistant' && $json && isset($json['summary'])): ?>
      <?php
        $summary = (string)($json['summary'] ?? '');
        $suggestions = $json['suggestions'] ?? [];
        $hasSuggestions = is_array($suggestions) && count($suggestions) > 0;
        $raw = $json['raw'] ?? null;
      ?>

      <div class="alert alert-light border mb-3">
        <div class="fw-semibold mb-1">Summary</div>
        <div><?= nl2br(h($summary)) ?></div>
        <?php if (!$hasSuggestions && is_string($raw) && trim($raw) !== ''): ?>
          <hr>
          <div class="muted-small mb-1">Raw output (model didn’t return JSON):</div>
          <div class="chat-bubble"><?= h($raw) ?></div>
        <?php endif; ?>
      </div>

      <?php if ($hasSuggestions): ?>
        <div class="d-grid gap-3">
          <?php foreach ($suggestions as $sIdx => $s): ?>
            <?php
              $issue = (string)($s['issue'] ?? '');
              $evidence = (string)($s['evidence'] ?? '');
              $why = (string)($s['why_it_matters'] ?? '');
              $fix = (string)($s['fix'] ?? '');
              $priority = (string)($s['priority'] ?? 'Unknown');
              $borderClass = border_class_for_priority($priority);

              // Unique collapse IDs for AJAX-appended content
              $base = unique_id('m');
              $eId = $base . "_e_" . $sIdx;
              $wId = $base . "_w_" . $sIdx;
            ?>

            <div class="card suggestion-card <?= h($borderClass) ?> border shadow-sm">
              <div class="card-body">

                <!-- Priority badge at top -->
                <div class="d-flex justify-content-end mb-2">
                  <span class="badge <?= h(badge_class_for_priority($priority)) ?>">
                    <?= h($priority) ?>
                  </span>
                </div>

                <div class="fw-semibold mb-2">
                  <?= h($issue ?: "Suggestion " . ($sIdx + 1)) ?>
                </div>

                <?php if ($fix !== ''): ?>
                  <div class="muted-small fw-semibold">Fix</div>
                  <div class="chat-bubble mb-3"><?= nl2br(h($fix)) ?></div>
                <?php endif; ?>

                <!-- Buttons -->
                <div class="d-flex gap-2 flex-wrap">
                  <?php if (trim($evidence) !== ''): ?>
                    <button class="btn btn-outline-secondary btn-sm"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#<?= h($eId) ?>"
                            aria-expanded="false"
                            aria-controls="<?= h($eId) ?>">
                      Evidence
                    </button>
                  <?php endif; ?>

                  <?php if (trim($why) !== ''): ?>
                    <button class="btn btn-outline-secondary btn-sm"
                            type="button"
                            data-bs-toggle="collapse"
                            data-bs-target="#<?= h($wId) ?>"
                            aria-expanded="false"
                            aria-controls="<?= h($wId) ?>">
                      Why it matters
                    </button>
                  <?php endif; ?>
                </div>

                <?php if (trim($evidence) !== ''): ?>
                  <div class="collapse mt-3" id="<?= h($eId) ?>">
                    <div class="p-2 bg-light border rounded chat-bubble">
                      <?= nl2br(h($evidence)) ?>
                    </div>
                  </div>
                <?php endif; ?>

                <?php if (trim($why) !== ''): ?>
                  <div class="collapse mt-3" id="<?= h($wId) ?>">
                    <div class="p-2 bg-light border rounded chat-bubble">
                      <?= nl2br(h($why)) ?>
                    </div>
                  </div>
                <?php endif; ?>

              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

    <?php else: ?>
      <div class="p-2 rounded bg-white border chat-bubble"><?= nl2br(h($content)) ?></div>
    <?php endif; ?>
  </div>
  <?php
  return ob_get_clean();
}

if (!isset($_SESSION['conversation_id'])) {
  $_SESSION['conversation_id'] = create_conversation("Usability Review Chat");
}
$cid = (int)$_SESSION['conversation_id'];

$action = $_POST['action'] ?? null;

// Load document
if ($action === null && (isset($_FILES['pdf']) || isset($_POST['text']))) {
  try {
    $docText = '';

    if (!empty($_POST['text'])) {
      $docText = trim((string)$_POST['text']);
    } elseif (isset($_FILES['pdf']) && $_FILES['pdf']['error'] === UPLOAD_ERR_OK) {
      $docText = extract_pdf_text($_FILES['pdf']['tmp_name']);
    }

    $docText = ensure_utf8($docText);

    if ($docText === '') {
      echo safe_json_encode(['ok' => false, 'error' => 'No text extracted. If PDF is scanned, use OCR.']);
      exit;
    }

    $_SESSION['doc_text'] = $docText;
    echo safe_json_encode(['ok' => true, 'chars' => strlen($docText)]);
  } catch (Throwable $e) {
    echo safe_json_encode(['ok' => false, 'error' => $e->getMessage()]);
  }
  exit;
}

if ($action === 'new_chat') {
  $_SESSION['conversation_id'] = create_conversation("Usability Review Chat");
  unset($_SESSION['doc_text']);
  echo safe_json_encode(['ok' => true]);
  exit;
}

if ($action === 'chat') {
  try {
    $docText = (string)($_SESSION['doc_text'] ?? '');
    if (trim($docText) === '') throw new RuntimeException("No document loaded.");

    $msg = ensure_utf8(trim((string)($_POST['message'] ?? '')));
    if ($msg === '') throw new RuntimeException("Message empty.");

    log_message($cid, 'user', $msg);
    $createdUser = date('Y-m-d H:i:s');

    $history = get_messages($cid, 50);
    $gen = generate_usability_suggestions($docText, $msg, $history);

    $assistantText = safe_json_encode($gen['result'], JSON_PRETTY_PRINT);

    $meta = [
      'top_snippets' => array_map(fn($s) => [
        'score' => $s['score'],
        'text'  => $s['text'],
      ], $gen['top_snippets']),
    ];

    log_message($cid, 'assistant', $assistantText, $meta);
    $createdAsst = date('Y-m-d H:i:s');

    $userHtml = render_message_html('user', $msg, $createdUser);
    $asstHtml = render_message_html('assistant', $assistantText, $createdAsst);

    echo safe_json_encode([
      'ok' => true,
      'append_html' => $userHtml . $asstHtml
    ]);
  } catch (Throwable $e) {
    echo safe_json_encode(['ok' => false, 'error' => $e->getMessage()]);
  }
  exit;
}

echo safe_json_encode(['ok' => false, 'error' => 'Invalid request']);
