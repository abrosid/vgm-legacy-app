<?php

/** @param mixed $val
 *  @return array|string
 */
function db_escape($val)
{
  if (is_array($val))
  {
    foreach ($val as $key => $v) $val[$key] = db_escape($v);
    return $val;
  }
  if ($val === null) return '';
  return addslashes((string)$val);
}

/** @param mixed $s */
function h($s): string
{
  return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

/** @param mixed $default
 *  @return mixed
 */
function get_param(string $name, $default = null)
{
  if (isset($_GET[$name])) return $_GET[$name];
  return $default;
}

/** @param mixed $default
 *  @return mixed
 */
function post_param(string $name, $default = null)
{
  if (isset($_POST[$name])) return $_POST[$name];
  return $default;
}

function redirect(string $url): void
{
  header('Location: ' . $url);
  exit;
}

function url(array $params = array(), bool $keep_current = false): string
{
  $query = $keep_current ? $_GET : array();
  foreach ($params as $key => $val)
  {
    if ($val === null) unset($query[$key]);
    else $query[$key] = $val;
  }
  if (!count($query)) return 'index.php';
  return 'index.php?' . h(http_build_query($query));
}

/** @param mixed $subject
 *  @return string|false
 */
function str_match(string $pattern, $subject, int $group = 0)
{
  if (!preg_match($pattern, (string)$subject, $m)) return false;
  return isset($m[$group]) ? $m[$group] : false;
}

function app_mb_ucfirst(string $s): string
{
  return mb_strtoupper(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
}

function app_mb_lcfirst(string $s): string
{
  return mb_strtolower(mb_substr($s, 0, 1, 'UTF-8'), 'UTF-8') . mb_substr($s, 1, null, 'UTF-8');
}

function is_ico(string $s): bool
{
  return str_match('/^\d{8}$/', trim($s)) !== false;
}

function format_date(?string $date, string $empty = '–'): string
{
  if (!$date || $date == '0000-00-00' || $date == '0000-00-00 00:00:00') return $empty;
  return date('j. n. Y', strtotime($date));
}

function format_datetime(?string $date, string $empty = '–'): string
{
  if (!$date || $date == '0000-00-00 00:00:00') return $empty;
  return date('j. n. Y H:i', strtotime($date));
}

/** @param int|float|string|null $m2 */
function format_area($m2): string
{
  $m2 = (float)($m2 ?? 0);
  if ($m2 >= 10000) return number_format($m2 / 10000, 2, ',', ' ') . ' ha';
  return number_format($m2, 0, ',', ' ') . ' m²';
}

/** @param int|string $num
 *  @param int|string $den
 */
function format_share($num, $den): string
{
  if ($num == $den) return 'celý';
  return $num . '/' . $den;
}

function trim_text(string $s, int $length = 80): string
{
  if (strlen($s) <= $length) return $s;
  return mb_substr($s, 0, $length, 'UTF-8') . '…';
}

function owner_type_label(string $type, bool $lower = false): string
{
  switch ($type)
  {
    case 'F':
      $label = 'Fyzická osoba';
      break;
    case 'P':
      $label = 'Právnická osoba';
      break;
    default:
      $label = 'Neurčeno';
  }

  if ($lower) $label = app_mb_lcfirst($label);

  return $label;
}

/** @param array<string, mixed> $r */
function owner_name(array $r): string
{
  if ($r['type'] == 'P') return (string)($r['last_name'] ?? '');
  return trim(($r['title'] ?? '') . ' ' . ($r['first_name'] ?? '') . ' ' . ($r['last_name'] ?? ''));
}

/** @param int|string $id */
function get_municipality_name($id): ?string
{
  global $db;

  $r = $db->queryOneResult("select name from municipalities where id = " . intval($id));
  return $r['name'] ?? null;
}

/** @param int|string $owner_id */
function owner_parcel_count($owner_id): int
{
  global $db;

  $r = $db->queryOneResult("select count(*) as cnt from ownerships where owner_id = " . intval($owner_id));
  return $r ? (int)$r['cnt'] : 0;
}

/** @param int|string $owner_id
 *  @return array{cnt: int, area: int|float}
 */
function owner_parcels_in_municipality($owner_id, string $municipality): array
{
  $result = array('cnt' => 0, 'area' => 0);

  $parcels = owner_parcels($owner_id);
  if (!count($parcels)) return $result;

  foreach ($parcels as $p)
  {
    if (mb_stripos((string)($p['municipality_name'] ?? ''), $municipality, 0, 'UTF-8') === false) continue;
    $result['cnt']++;
    $result['area'] += $p['area_m2'] * $p['share_num'] / $p['share_den'];
  }

  return $result;
}

/** @param int|string $owner_id
 *  @return list<array<string, mixed>>
 */
function owner_parcels($owner_id): array
{
  global $db;

  $list = array();

  $res = $db->query("select os.id as ownership_id, os.share_num, os.share_den, os.lv_number,
      p.id, p.cadastral_area, p.cadastral_code, p.parcel_number, p.area_m2, p.land_type,
      m.name as municipality_name
    from ownerships os
    left join parcels p on p.id = os.parcel_id
    left join municipalities m on m.id = p.municipality_id
    where os.owner_id = " . intval($owner_id) . "
    order by m.name, p.cadastral_area, p.parcel_number");

  if (!$res) return $list;

  while ($r = $res->fetch_assoc())
  {
    $list[] = $r;
  }

  return $list;
}

function app_log(string $file, string $msg): void
{
  $line = date('Y-m-d H:i:s') . ' ' . $msg . PHP_EOL;
  @file_put_contents(LOG_DIR . '/' . $file, $line, FILE_APPEND);
}

function log_access(string $page): void
{
  global $db;

  $user = isset($_SESSION['user']) ? $_SESSION['user'] : '';
  $ip = isset($_SERVER['REMOTE_ADDR']) ? $_SERVER['REMOTE_ADDR'] : '127.0.0.1';

  $db->query("insert into access_log (page, ip, user_name, created_at)
    values ('" . db_escape(substr($page, 0, 255)) . "', '" . db_escape($ip) . "', '" . db_escape($user) . "', now())");
}

function flash_set(string $msg, string $type = 'ok'): void
{
  $_SESSION['flash'][] = array('msg' => $msg, 'type' => $type);
}

function flash_show(): string
{
  if (empty($_SESSION['flash'])) return '';

  $html = '';
  foreach ($_SESSION['flash'] as $f)
  {
    $html .= '<div class="flash flash_' . $f['type'] . '">' . h($f['msg']) . '</div>';
  }
  unset($_SESSION['flash']);

  return $html;
}

/** @param mixed $selected */
function select_options(array $options, $selected = null): string
{
  $html = '';
  foreach ($options as $key => $title)
  {
    $html .= '<option value="' . h($key) . '"' . ((string)$key === (string)$selected ? ' selected' : '') . '>' . h($title) . '</option>';
  }
  return $html;
}
