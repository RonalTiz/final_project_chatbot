<?php
use Smalot\PdfParser\Parser;

require_once __DIR__ . '/utf8.php';

function run_cmd(string $cmd, ?string &$out = null, ?int &$code = null): void {
    $lines = [];
    exec($cmd . " 2>&1", $lines, $exitCode);
    $out = implode("\n", $lines);
    $code = $exitCode;
}

function extract_pdf_text_fast(string $tmpPath): string {
    $parser = new Parser();
    $pdf = $parser->parseFile($tmpPath);
    $text = $pdf->getText();

    $text = preg_replace("/\r\n|\r/", "\n", $text);
    $text = preg_replace("/[ \t]+/", " ", $text);
    return trim(ensure_utf8($text));
}

/**
 * OCR a PDF using pdftoppm (PDF->PNG) + tesseract (PNG->text)
 *
 * @param string $pdfPath
 * @param int $maxPages OCR only first N pages for speed
 * @param int $dpi 200–300 recommended
 * @param string $lang tesseract language code (eng)
 */
function ocr_pdf_with_tesseract(string $pdfPath, int $maxPages = 5, int $dpi = 250, string $lang = 'eng'): string {
    $cfg = require __DIR__ . '/config.php';

    $tesseract = $cfg['tesseract_path'] ?? 'tesseract';
    $pdftoppm  = $cfg['pdftoppm_path'] ?? 'pdftoppm';

    // temp workdir
    $workDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . "ocr_" . bin2hex(random_bytes(6));
    if (!mkdir($workDir, 0777, true) && !is_dir($workDir)) {
        throw new RuntimeException("Failed to create OCR temp directory.");
    }

    try {
        $prefix = $workDir . DIRECTORY_SEPARATOR . "page";

        // Convert PDF pages -> PNGs
        // -f 1 -l N : first page to last page
        // -r DPI : resolution
        $pdfArg = escapeshellarg($pdfPath);
        $cmd = "{$pdftoppm} -png -r " . (int)$dpi . " -f 1 -l " . (int)$maxPages . " {$pdfArg} " . escapeshellarg($prefix);

        run_cmd($cmd, $convOut, $convCode);
        if ($convCode !== 0) {
            throw new RuntimeException("pdftoppm failed:\n" . $convOut);
        }

        // OCR each generated PNG
        $texts = [];
        $images = glob($workDir . DIRECTORY_SEPARATOR . "page-*.png");

        if (!$images) {
            // Some poppler versions output page-1.png vs page-01.png; glob handles both with page-*.png
            throw new RuntimeException("No images produced by pdftoppm for OCR.");
        }

        // Sort by page number
        natsort($images);

        foreach ($images as $imgPath) {
            $imgArg = escapeshellarg($imgPath);

            // Output to stdout: tesseract image stdout -l eng
            $cmd2 = "{$tesseract} {$imgArg} stdout -l " . escapeshellarg($lang);

            run_cmd($cmd2, $ocrOut, $ocrCode);
            if ($ocrCode === 0 && trim($ocrOut) !== '') {
                $texts[] = $ocrOut;
            }
        }

        $full = trim(implode("\n\n", $texts));
        $full = preg_replace("/\r\n|\r/", "\n", $full);
        $full = preg_replace("/[ \t]+/", " ", $full);

        return trim(ensure_utf8($full));
    } finally {
        // Cleanup temp dir
        if (is_dir($workDir)) {
            foreach (glob($workDir . DIRECTORY_SEPARATOR . "*") as $f) {
                @unlink($f);
            }
            @rmdir($workDir);
        }
    }
}

/**
 * Main entry: extract text; if too short, OCR fallback
 */
function extract_pdf_text(string $tmpPath): string {
    $text = extract_pdf_text_fast($tmpPath);

    // If extraction looks empty (scanned PDF), do OCR fallback
    // Tune threshold: 200–800 depending on your docs
    if (mb_strlen($text) < 300) {
        $ocr = ocr_pdf_with_tesseract($tmpPath, maxPages: 6, dpi: 250, lang: 'eng');

        // Prefer OCR if it produced more usable text
        if (mb_strlen($ocr) > mb_strlen($text)) {
            $text = $ocr;
        }
    }

    return trim($text);
}
