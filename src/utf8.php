<?php
function ensure_utf8(string $s): string {
    $s = str_replace("\0", "", $s);

    if (mb_check_encoding($s, 'UTF-8')) {
        return $s;
    }

    $converted = @mb_convert_encoding(
        $s,
        'UTF-8',
        'UTF-8, Windows-1252, ISO-8859-1'
    );

    if ($converted !== false && mb_check_encoding($converted, 'UTF-8')) {
        return $converted;
    }

    return iconv('UTF-8', 'UTF-8//IGNORE', $s) ?: '';
}
