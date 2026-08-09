<?php
/**
 * Единая точка подключения PForm2 ReportEngine — вместо хардкода
 * '/home/evge/Desktop/PForm2/...' в каждом из ~60 отчётов. Путь ищется
 * по цепочке, ничего не привязано к конкретной машине разработчика.
 */
declare(strict_types=1);

$candidates = [];

if ($env = getenv('PFORM2_PATH')) {
    $candidates[] = rtrim($env, '/') . '/ReportEngine/src/ReportEngine.php';
}

// Обычная раскладка при разработке — PForm2 лежит рядом с проектом
// (~/Desktop/ims2 и ~/Desktop/PForm2).
$candidates[] = dirname(__DIR__, 2) . '/PForm2/ReportEngine/src/ReportEngine.php';

// Десктоп-поставка (IMSD и т.п.) — PForm2 упакован внутрь проекта.
$candidates[] = __DIR__ . '/../PForm2/ReportEngine/src/ReportEngine.php';

foreach ($candidates as $path) {
    if (is_file($path)) {
        require_once $path;
        return;
    }
}

throw new RuntimeException(
    'PForm2 ReportEngine not found. Set PFORM2_PATH env var, or place PForm2/ ' .
    'next to the project, or bundle it as ' . __DIR__ . '/../PForm2/.'
);
