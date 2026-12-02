<?php
// Предполётная проверка после загрузки сайта на виртуальный хостинг.
// Откройте https://ваш-домен/deploy/check.php — и УДАЛИТЕ файл после проверки.
// Ничего не меняет, только читает конфигурацию и пробует соединения.
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');

$checks = [];
function check(string $name, bool $ok, string $hint = ''): void {
    global $checks;
    $checks[] = [$name, $ok, $hint];
}

// PHP и расширения
check('PHP 8.1 или новее (у вас ' . PHP_VERSION . ')', version_compare(PHP_VERSION, '8.1.0', '>='),
    'В панели хостинга выберите для сайта PHP 8.1+.');
foreach (['pdo_mysql' => 'pdo_mysql (доступ к MySQL)', 'mbstring' => 'mbstring (кириллица)',
    'session' => 'session (вход в панель)', 'json' => 'json'] as $ext => $label) {
    check("Расширение $label", extension_loaded($ext), 'Включается в панели хостинга, раздел «Настройки PHP».');
}
check('Отправка почты (mail)', function_exists('mail'),
    'На большинстве хостингов есть. Уведомления о заявках и анкетах не будут уходить.');

// config.php
$cfgFile = __DIR__ . '/../api/config.php';
check('Файл api/config.php создан', is_file($cfgFile), 'Скопируйте api/config.sample.php в api/config.php и заполните.');
$cfg = [];
if (is_file($cfgFile)) {
    $cfg = (array)require $cfgFile;
    check('config.php заполнен (нет «ИМЯ_БАЗЫ» и «ЗАМЕНИТЕ…»)',
        !preg_match('/ИМЯ_БАЗЫ|ПОЛЬЗОВАТЕЛЬ|ЗАМЕНИТЕ/', (string)($cfg['db_dsn'] ?? '') . (string)($cfg['db_user'] ?? '') . (string)($cfg['secret'] ?? '')),
        'Откройте config.php и впишите данные базы и случайную строку secret.');
    check('secret длиной от 32 символов', mb_strlen((string)($cfg['secret'] ?? '')) >= 32, 'Любая случайная строка, например: ' . bin2hex(random_bytes(16)));
    check('notify_email задан', (bool)filter_var(explode(',', (string)($cfg['notify_email'] ?? ''))[0], FILTER_VALIDATE_EMAIL),
        'Сюда приходят уведомления о заявках и анкетах.');
}

// База и таблицы
if ($cfg && !preg_match('/ИМЯ_БАЗЫ/', (string)($cfg['db_dsn'] ?? ''))) {
    try {
        $pdo = new PDO($cfg['db_dsn'], $cfg['db_user'] ?? null, $cfg['db_pass'] ?? null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
        check('Подключение к базе данных', true);
        $tables = array_map('strtolower', $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN));
        foreach (['requests', 'joins', 'news', 'admins', 'audit', 'hits'] as $t) {
            check("Таблица «$t»", in_array($t, $tables, true), 'Откройте api/setup.php — он создаст недостающие таблицы.');
        }
        if (in_array('news', $tables, true)) {
            $cols = array_map('strtolower', $pdo->query('SHOW COLUMNS FROM news')->fetchAll(PDO::FETCH_COLUMN));
            foreach (['kind', 'tags', 'subtitle', 'image'] as $c) {
                check("Колонка news.$c (типы и теги публикаций)", in_array($c, $cols, true), 'Откройте api/setup.php — он добавит колонки в существующую базу.');
            }
        }
        $admins = (int)$pdo->query('SELECT COUNT(*) FROM admins')->fetchColumn();
        check('Главный администратор создан', $admins > 0, 'Откройте api/setup.php и создайте главного администратора.');
    } catch (Throwable $e) {
        check('Подключение к базе данных', false, 'Проверьте db_dsn, пользователя и пароль в config.php.');
    }
}

// Защита служебных файлов
$setupGone = !is_file(__DIR__ . '/../api/setup.php');
check('api/setup.php отсутствует на хостинге', $setupGone, 'После создания администратора файл нужно удалить с хостинга.');

// HTTPS
$https = (($_SERVER['HTTPS'] ?? '') !== '' && $_SERVER['HTTPS'] !== 'off') || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
check('Сайт открыт по HTTPS', $https, 'Включите бесплатный SSL-сертификат (Let\'s Encrypt) в панели хостинга и редирект на https.');

$okAll = true;
foreach ($checks as [, $ok]) { if (!$ok) { $okAll = false; break; } }
?>
<!doctype html>
<html lang="ru">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex"><title>Проверка установки · БПЗ</title>
<style>
body{font:15px/1.5 -apple-system,Segoe UI,Roboto,sans-serif;background:#f6f5f2;color:#232323;margin:0;padding:24px}
main{max-width:680px;margin:0 auto;background:#fff;border-radius:12px;padding:24px 28px;box-shadow:0 2px 12px #0001}
h1{font-size:22px;margin:0 0 16px}.ok{color:#157f3d}.bad{color:#b3261e}
li{margin:8px 0}.hint{color:#666;font-size:13px}.banner{padding:12px 16px;border-radius:8px;margin:16px 0;font-weight:600}
.banner--ok{background:#e6f4ea;color:#157f3d}.banner--bad{background:#fdecea;color:#b3261e}
.warn{background:#fff8e1;color:#8d6e00;padding:12px 16px;border-radius:8px;margin-top:20px;font-size:14px}
</style></head>
<body><main>
<h1>Проверка установки сайта БПЗ</h1>
<div class="banner <?= $okAll ? 'banner--ok' : 'banner--bad' ?>">
<?= $okAll ? '✔ Всё готово к работе.' : '✖ Есть замечания — см. список ниже.' ?>
</div>
<ul>
<?php foreach ($checks as [$name, $ok, $hint]): ?>
<li class="<?= $ok ? 'ok' : 'bad' ?>"><?= $ok ? '✔' : '✖' ?> <?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>
<?php if (!$ok && $hint !== ''): ?><br><span class="hint"><?= htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?></li>
<?php endforeach; ?>
</ul>
<div class="warn"><b>Обязательно:</b> удалите этот файл (<code>deploy/check.php</code>) после проверки,
а также <code>api/setup.php</code> после создания администратора.</div>
</main></body></html>
