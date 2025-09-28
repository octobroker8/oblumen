<?php
// /api/amcharts/data.php
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

require_once __DIR__ . '/classes/db.class.php';
require_once __DIR__ . '/classes/core.class.php';

$db = new sql_db();
if (!$db->getConnect()) {
  echo json_encode(['error' => 'Falha na conexão com o banco de dados.']);
  exit;
}

/* ------------------------- INPUTS ------------------------- */
// aceita ?symbol= ou ?pair=
$rawPair = $_GET['symbol'] ?? $_GET['pair'] ?? 'BTCUSDT';
$rawPair = strtoupper($rawPair);
// remove separadores e não alfanuméricos: "BTC/USDT" -> "BTCUSDT"
$currency_k = preg_replace('/[^A-Z0-9]/', '', $rawPair);

// quantidade de candles (padrão 300)
$limit = isset($_GET['limit']) ? max(10, min((int)$_GET['limit'], 2000)) : 300;

// type=history | last (padrão history)
$type = $_GET['type'] ?? 'history';

// tf é aceito só por compatibilidade visual
$tf = $_GET['tf'] ?? '1m';

/* ---------------------- FUNÇÕES AUX ----------------------- */
function rowToCandle(array $row): array {
  // time_end costuma vir em segundos
  $t = (int)$row['timestamp'];
  if ($t < 1e12) $t *= 1000; // segundos -> ms

  $o = (float)$row['open'];
  $c = (float)($row['close'] ?? $o);
  $h = isset($row['high']) ? (float)$row['high'] : max($o, $c);
  $l = isset($row['low'])  ? (float)$row['low']  : min($o, $c);

  // garante coerência
  $maxOC = max($o, $c);
  $minOC = min($o, $c);
  if ($h < $maxOC) $h = $maxOC;
  if ($l > $minOC) $l = $minOC;

  return ['t' => $t, 'o' => $o, 'h' => $h, 'l' => $l, 'c' => $c];
}

/* ---------------------- CONSULTAS ------------------------- */
if ($type === 'last') {
  $q = "
    SELECT 
      amount   AS `open`,
      profit   AS `close`,
      (amount) AS `high`,
      (amount) AS `low`,
      time_end AS `timestamp`
    FROM lots
    WHERE currency_k = '" . $db->escape($currency_k) . "'
    ORDER BY id DESC
    LIMIT 1
  ";
  $row = $db->assoc($q);

  if (!$row) { echo json_encode([]); $db->connectClose(); exit; }

  echo json_encode(rowToCandle($row), JSON_UNESCAPED_UNICODE);
  $db->connectClose();
  exit;
}

// HISTORY (padrão)
$q = "
  SELECT 
    amount   AS `open`,
    profit   AS `close`,
    (amount) AS `high`,
    (amount) AS `low`,
    time_end AS `timestamp`
  FROM lots
  WHERE currency_k = '" . $db->escape($currency_k) . "' AND status = 1
  ORDER BY time_end DESC
  LIMIT {$limit}
";
$rows = $db->read_query($q);

if (!$rows) { echo json_encode([]); $db->connectClose(); exit; }

// Inverte para ordem crescente de tempo (amCharts prefere crescente)
$rows = array_reverse($rows);

$out = [];
$lastT = 0;
foreach ($rows as $r) {
  $c = rowToCandle($r);
  // evita timestamps duplicados (milissegundos iguais)
  if ($c['t'] <= $lastT) $c['t'] = $lastT + 1;
  $lastT = $c['t'];
  $out[] = $c;
}

echo json_encode($out, JSON_UNESCAPED_UNICODE);
$db->connectClose();
