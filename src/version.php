<?php
/**
 * version.php — билд-версия, вычисляемая из состояния исходников.
 *
 * Меняется автоматически при любой правке любого .php/.js/.css файла —
 * не требует ручного бампа номера версии. Нужно, чтобы при спорах
 * "та ли версия была прислана" версию можно было увидеть на экране
 * и в сообщениях об ошибках, а не гадать.
 */

header('Content-Type: application/json; charset=utf-8');

function version_scan_dir(string $dir, array &$latest, string &$agg): void {
    $skip = ['.git', 'node_modules', 'vendor', 'data', 'logs', '.cache'];
    $items = @scandir($dir);
    if ($items === false) return;

    foreach ($items as $item) {
        if ($item === '.' || $item === '..' || in_array($item, $skip, true)) continue;
        $path = $dir . '/' . $item;

        if (is_dir($path)) {
            version_scan_dir($path, $latest, $agg);
            continue;
        }

        if (!preg_match('/\.(php|js|css|html)$/', $item)) continue;

        $mtime = filemtime($path);
        $size  = filesize($path);
        $agg  .= $path . $size . $mtime;
        if ($mtime > $latest[0]) $latest[0] = $mtime;
    }
}

$latest = [0];
$agg = '';
version_scan_dir(__DIR__, $latest, $agg);

$hash = substr(md5($agg), 0, 8);
$version = ($latest[0] ? date('Y-m-d H:i', $latest[0]) : 'unknown') . '-' . $hash;

echo json_encode(['version' => $version]);
