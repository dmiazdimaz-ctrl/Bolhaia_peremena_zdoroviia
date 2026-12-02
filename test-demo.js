// Smoke-тест демо-режима store.js в Node: стабы браузерных API + прогон новых функций.
const fs = require("fs");

// --- стабы браузера ---
const mem = {};
global.localStorage = { getItem: (k) => mem[k] ?? null, setItem: (k, v) => { mem[k] = String(v); }, removeItem: (k) => { delete mem[k]; } };
global.location = { protocol: "file:" }; // file: => apiReady = false, демо-режим
global.fetch = () => Promise.reject(new Error("no network in demo"));
global.document = { querySelector: () => null, querySelectorAll: () => [] };
global.crypto = require("crypto").webcrypto;
// xlsx.js нужен только для exportRequests/exportJoins — стаб.
global.buildXlsx = (head, rows) => ({ head, rows });

eval(fs.readFileSync("store.js", "utf8") + "\n;global.Store = Store; global.JOIN_STATUS = JOIN_STATUS; global.JOIN_ROLE_NAMES = JOIN_ROLE_NAMES; global.NEWS_TAGS = NEWS_TAGS;");

(async () => {
  const assert = (cond, msg) => { if (!cond) { console.error("FAIL:", msg); process.exit(1); } console.log("ok:", msg); };

  assert(await Store.isDemo(), "демо-режим включён без сервера");

  // вход координатором
  await Store.login("coord", "demo");
  assert(true, "вход координатора (demo/demo)");

  // --- анкеты ---
  const before = (await Store.joins()).length;
  await Store.submitJoin({ role: "parent", fio: "Иванова Анна", org: "Школа № 1", detail: "3А", contact: "+7 900 111-22-33", comment: "", consent: true });
  assert((await Store.joins()).length === before + 1, "анкета родителя сохранена");

  const bad = async (j, msg) => { try { await Store.submitJoin(j); console.error("FAIL: " + msg); process.exit(1); } catch (e) { console.log("ok: отклонено —", e.message); } };
  await bad({ role: "alien", fio: "X", org: "Ш", contact: "+7 900 111-22-33", consent: true }, "неизвестная роль должна отклоняться");
  await bad({ role: "parent", fio: "", org: "Ш", contact: "+7 900 111-22-33", consent: true }, "пустое ФИО");
  await bad({ role: "teacher", fio: "X", org: "", contact: "+7 900 111-22-33", consent: true }, "педагог без школы");
  await bad({ role: "medic", fio: "X", org: "Поликлиника", contact: "123", consent: true }, "короткий контакт");
  await bad({ role: "parent", fio: "X", org: "Ш", contact: "+7 900 111-22-33", consent: false }, "без согласия");
  await Store.submitJoin({ role: "activist", fio: "Активный Гражданин", contact: "act@example.ru", consent: true });
  assert(true, "активист без организации — можно");

  const joins = await Store.joins();
  await Store.setJoinStatus(joins[0].id, "work");
  assert((await Store.joins())[0].status === "work", "статус анкеты меняется");
  const x = await Store.exportJoins();
  assert(x.rows.length === joins.length && x.head[1] === "Кто", "выгрузка анкет в xlsx");
  try { await Store.deleteJoin(joins[0].id); console.error("FAIL: координатор удалил анкету"); process.exit(1); }
  catch (e) { console.log("ok: координатору удаление анкет запрещено"); }
  await Store.logout(); await Store.login("admin", "demo");
  await Store.deleteJoin(joins[0].id);
  assert((await Store.joins()).length === joins.length - 1, "главный администратор удаляет анкету");

  // --- публикации ---
  await Store.addNews({ kind: "news", title: "Отчёт об осмотре", tags: ["zrenie", "osanka"], subtitle: "Подзаг", text: "Текст", url: "" });
  await Store.addNews({ kind: "method", title: "Памятка по осанке", tags: ["osanka"], url: "https://example.ru/osanka.pdf" });
  await Store.addNews({ kind: "press", title: "Сюжет на Губернии", tags: ["pitanie"], url: "https://tv-gubernia.ru/x" });
  await Store.addNews({ title: "Без типа — станет новостью", tags: [] });
  try { await Store.addNews({ kind: "method", title: "Памятка без ссылки" }); console.error("FAIL: методика без PDF принята"); process.exit(1); }
  catch (e) { console.log("ok: методика без ссылки отклонена"); }

  const all = await Store.listNews();
  assert(all.length === 4, "всего 4 публикации");
  assert((await Store.listNews({ kind: "news" })).length === 2, "фильтр kind=news (вкл. публикацию без типа)");
  assert((await Store.listNews({ kind: "method" })).length === 1, "фильтр kind=method");
  assert((await Store.listNews({ tag: "zrenie" })).length === 1, "фильтр tag=zrenie");
  assert((await Store.listNews({ tag: "osanka" })).length === 2, "фильтр tag=osanka");
  assert((await Store.listNews({ kind: "press", tag: "pitanie" })).length === 1, "kind+tag вместе");

  // --- сводка с анкетами ---
  const sum = await Store.summary();
  assert(sum.joins && typeof sum.joins.total === "number" && sum.joins.byRole, "сводка содержит блок анкет");
  assert(sum.total === 3, "заявки в сводке как раньше");

  // --- права: наблюдателю анкеты недоступны ---
  await Store.logout();
  await Store.login("viewer", "demo");
  try { await Store.joins(); console.error("FAIL: наблюдатель увидел анкеты"); process.exit(1); }
  catch (e) { console.log("ok: наблюдателю анкеты запрещены"); }

  console.log("\nВсе проверки пройдены.");
})().catch((e) => { console.error("FAIL (исключение):", e); process.exit(1); });
