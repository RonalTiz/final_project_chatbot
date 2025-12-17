<?php
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/db.php';

session_start();

if (!isset($_SESSION['conversation_id'])) {
    $_SESSION['conversation_id'] = create_conversation("Usability Review Chat");
  }
  $cid = (int)$_SESSION['conversation_id'];
  $messages = get_messages($cid, 200);

  $docLoaded = isset($_SESSION['doc_text']) && trim((string)$_SESSION['doc_text']) !== '';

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

            function h($s): string {
                return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
              }
              ?>
              <!doctype html>
              <html>
                <head>
                  <meta charset="utf-8"/>
                  <meta name="viewport" content="width=device-width, initial-scale=1"/>
                  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
                <title>Ronald's Fee Usability Chatbot</title>
                  <style>
                    .chat-bubble { white-space: pre-wrap;
                    margin-left: auto;
                    margin-right: auto;
                    max-width: 85%;
                    text-align: left; }
                    .evidence-content{
                      padding: 1rem;     
                      margin-left: auto;
                      margin-right: auto;
                      max-width: 85%;
                      text-align: left;
                    }
                    .suggestion-card { border-left-width: .4rem; }
                    .border-priority-high { border-left-color: #dc3545 !important; }
                    .border-priority-med { border-left-color: #ffc107 !important; }
                    .border-priority-low { border-left-color: #6c757d !important; }
                    .border-priority-unknown { border-left-color: #0dcaf0 !important; }
                    .muted-small { font-size: .85rem; color: #6c757d; }
                  </style>
                </head>
                <body class="bg-light">
                  <div class="container py-4">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                    <h3 class="m-0">Ronald's Fee Usability Chatbot</h3>
                      <form method="post" action="chat.php" class="m-0">
                        <input type="hidden" name="action" value="new_chat"/>
                      <button class="btn btn-outline-secondary btn-sm">New Chat</button>
                      </form>
                    </div>

                    <div class="card mb-3 shadow-sm">
                    <div class="card-header">1) Provide a document</div>
                      <div class="card-body">
                        <form id="docForm" class="row g-3" enctype="multipart/form-data">
                          <div class="col-md-6">
                          <label class="form-label">Upload PDF (text-based)</label>
                            <input class="form-control" type="file" name="pdf" accept="application/pdf">
                          <div class="form-text">If the PDF is scanned images, you’ll need OCR.</div>
                          </div>
                          <div class="col-md-6">
                          <label class="form-label">Or paste text</label>
                          <textarea class="form-control" name="text" rows="4" placeholder="Paste document text here..."></textarea>
                          </div>
                          <div class="col-12 d-flex align-items-center gap-2">
                          <button class="btn btn-primary" type="submit">Load Document</button>
                          <span id="docStatus" class="text-muted"></span>
                          </div>
                        </form>
                      </div>
                    </div>

                    <div class="card shadow-sm">
                    <div class="card-header">2) Chat</div>

                      <div class="card-body" style="max-height: 520px; overflow:auto;" id="chatBox">
                        <?php foreach ($messages as $msgIdx => $m): ?>
                        <?php
                        $role = (string)$m['role'];
                        $content = (string)$m['content'];
                        $created = (string)($m['created_at'] ?? '');
                        $json = ($role === 'assistant') ? try_decode_json($content) : null;
                        ?>

                        <div class="mb-4">
                          <div class="d-flex justify-content-between align-items-center mb-1">
                            <div class="small text-muted">
                            <strong><?= h($role) ?></strong>
                            <span class="ms-2"><?= h($created) ?></span>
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

                            // Stable unique collapse IDs for history view
                            $baseId = "m{$msgIdx}_s{$sIdx}";
                            $eId = $baseId . "_e";
                            $wId = $baseId . "_w";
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

                                <!-- Buttons (only show if content exists) -->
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
                              <div class="bg-light border rounded chat-bubble evidence-content">
                                <?= nl2br(h($evidence)) ?>
                              </div>
                            </div>
                            <?php endif; ?>

                            <?php if (trim($why) !== ''): ?>
                            <div class="collapse mt-3" id="<?= h($wId) ?>">
                              <div class="bg-light border rounded chat-bubble evidence-content">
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
                    <?php endforeach; ?>
                  </div>

                  <div class="card-footer">
                    <form id="chatForm" class="d-flex gap-2">
                      <input class="form-control" name="message"
                      placeholder="Ask for usability improvements (e.g., 'Top issues + quick wins for power users')"/>
                    <button class="btn btn-success" type="submit" id="sendBtn">Send</button>
                    </form>
                    <div class="form-text mt-2">
                      Try: “Give 10 issues, prioritize, and rewrite the Quickstart for power users.”
                    </div>
                  </div>
                </div>
              </div>

            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
              <script>
                let docLoaded = <?= $docLoaded ? 'true' : 'false' ?>;

                function scrollChatToBottom() {
                    const chatBox = document.getElementById('chatBox');
                    chatBox.scrollTop = chatBox.scrollHeight;
                  }
                  scrollChatToBottom();

                  document.getElementById('docForm').addEventListener('submit', async (e) => {
                    e.preventDefault();
                    const status = document.getElementById('docStatus');
                    status.textContent = 'Loading...';

                    const fd = new FormData(e.target);
                    const res = await fetch('chat.php', { method: 'POST', body: fd });
                    const data = await res.json();

                    if (data.ok) {
                        docLoaded = true;
                        status.textContent = `Loaded (${data.chars} chars).`;
                      } else {
                        status.textContent = data.error || 'Failed to load document.';
                      }
                  });

                  document.getElementById('chatForm').addEventListener('submit', async (e) => {
                    e.preventDefault();
                    if (!docLoaded) { alert("Load a document first."); return; }

                      const sendBtn = document.getElementById('sendBtn');
                      sendBtn.disabled = true;
                      sendBtn.textContent = "Sending...";

                      const fd = new FormData(e.target);
                      fd.append('action', 'chat');

                      try {
                        const res = await fetch('chat.php', { method: 'POST', body: fd });
                        const data = await res.json();

                        if (!data.ok) {
                            alert(data.error || 'Chat failed');
                            return;
                          }

                          const chatBox = document.getElementById('chatBox');
                          chatBox.insertAdjacentHTML('beforeend', data.append_html || '');
                          scrollChatToBottom();

                          e.target.reset();
                        } finally {
                          sendBtn.disabled = false;
                          sendBtn.textContent = "Send";
                        }
                    });
                  </script>
                </body>
              </html>
