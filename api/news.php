<?php
// Публичный список публикаций. Параметры GET:
//   kind  — тип: news (новости), analytics (аналитика), method (методические рекомендации), press (пресса о проекте);
//   tag   — направление: osanka, pitanie, repro, zrenie;
//   limit — 1..200, по умолчанию 50.
// Без параметров — все типы, новые сверху (поведение как раньше).
declare(strict_types=1);
require __DIR__ . '/lib.php';
require_method('GET');

$kind = (string)($_GET['kind'] ?? '');
$tag = (string)($_GET['tag'] ?? '');
$limit = max(1, min(200, (int)($_GET['limit'] ?? 50)));

$where = [];
$args = [];
if (in_array($kind, ['news', 'analytics', 'method', 'press'], true)) { $where[] = 'kind = ?'; $args[] = $kind; }
if (in_array($tag, ['osanka', 'pitanie', 'repro', 'zrenie'], true)) { $where[] = "tags LIKE ?"; $args[] = '%' . $tag . '%'; }

$sql = 'SELECT id, created_at, kind, tags, title, subtitle, text, url, image FROM news'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY created_at DESC, id DESC LIMIT ' . $limit;
$st = db()->prepare($sql);
$st->execute($args);
json_out(['ok' => true, 'news' => $st->fetchAll()]);
