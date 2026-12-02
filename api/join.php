<?php
// Приём анкет «Присоединиться к БПЗ»: родитель, педагог, медик, активист, школьник.
// Поля анкеты (по рекомендациям): ФИО, организация, уточнение, контакт.
//   parent    — школа (org), класс (detail)
//   teacher   — школа (org), предмет/должность (detail)
//   medic     — медучреждение (org), специализация (detail)
//   activist  — организация (org, необязательно), чем хочет помогать (detail)
//   schoolkid — школа (org), класс (detail)
declare(strict_types=1);
require __DIR__ . '/lib.php';
require_method('POST');
$d = body();

// Ловушка для ботов: скрытое поле должно остаться пустым.
if (str($d, 'website', 100) !== '') json_out(['ok' => true]);

rate_limit('join', 5, 3600);

const JOIN_ROLES = ['parent', 'teacher', 'medic', 'activist', 'schoolkid'];
const ROLE_NAMES_RU = [
    'parent' => 'Родитель', 'teacher' => 'Педагог', 'medic' => 'Медик',
    'activist' => 'Активист', 'schoolkid' => 'Школьник',
];

$role = (string)($d['role'] ?? '');
if (!in_array($role, JOIN_ROLES, true)) fail(422, 'Выберите, кто вы: родитель, педагог, медик, активист или школьник.');

$r = [
    'fio' => str($d, 'fio', 100), 'org' => str($d, 'org', 150),
    'detail' => str($d, 'detail', 150), 'contact' => str($d, 'contact', 150),
    'comment' => str($d, 'comment', 500),
];
if ($r['fio'] === '') fail(422, 'Укажите ФИО.');
if ($r['org'] === '' && $role !== 'activist') fail(422, $role === 'medic' ? 'Укажите медучреждение.' : 'Укажите школу.');
$contactDigits = strlen(preg_replace('/\D/', '', $r['contact']));
if ($contactDigits < 10 && !filter_var($r['contact'], FILTER_VALIDATE_EMAIL)) fail(422, 'Укажите телефон (не меньше 10 цифр) или email для связи.');
if (($d['consent'] ?? false) !== true) fail(422, 'Нужно согласие на обработку персональных данных.');

hit('join');
db()->prepare('INSERT INTO joins (created_at, role, fio, org, detail, contact, comment, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
    ->execute([now(), $role, $r['fio'], $r['org'], $r['detail'], $r['contact'], $r['comment'], 'new']);

$to = config()['notify_email'] ?? '';
if ($to) {
    $who = ROLE_NAMES_RU[$role];
    send_mail($to, "БПЗ: анкета «$who» — {$r['fio']}",
        "Новая анкета «Присоединиться к БПЗ».\n\nКто: $who\nФИО: {$r['fio']}\n" .
        ($r['org'] !== '' ? "Организация: {$r['org']}\n" : '') .
        ($r['detail'] !== '' ? "Уточнение: {$r['detail']}\n" : '') .
        "Контакт для связи: {$r['contact']}\n" .
        ($r['comment'] !== '' ? "Комментарий: {$r['comment']}\n" : '') .
        "\nВсе анкеты — в панели администратора, вкладка «Анкеты».");
}
json_out(['ok' => true]);
