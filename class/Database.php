<?php

class QueryResult
{
  public PDOStatement $stmt;
  public int $num_rows;

  public function __construct(PDOStatement $stmt)
  {
    $this->stmt = $stmt;
    $this->num_rows = $stmt->rowCount();
  }

  /** @return array<string, mixed>|false */
  public function fetch_assoc()
  {
    return $this->stmt->fetch(PDO::FETCH_ASSOC);
  }

  /** @return list<mixed>|false */
  public function fetch_row()
  {
    return $this->stmt->fetch(PDO::FETCH_NUM);
  }

  public function fetch_all(): array
  {
    return $this->stmt->fetchAll(PDO::FETCH_ASSOC);
  }
}

class Database
{
  public ?PDO $pdo = null;
  public array $bind_params = array();
  public int $query_count = 0;
  public bool $connected = false;
  public ?string $sql = null;
  /** @var string|false|null */
  public $last_id = null;
  public int $affected_rows = 0;
  public ?string $last_error = null;

  public function connect(): bool
  {
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $options = array(
      PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_czech_ci, SESSION sql_mode = ''",
      PDO::ATTR_EMULATE_PREPARES => true,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    );

    try
    {
      $this->pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    }
    catch (PDOException $e)
    {
      app_log('db_error.log', 'Connect: ' . $e->getMessage());
      $this->connected = false;
      return false;
    }

    $this->connected = true;
    return true;
  }

  public function isConnected(): bool
  {
    return $this->connected;
  }

  public function bindParam(string $id, $val): string
  {
    $orig_id = $id;
    $i = 2;

    while (isset($this->bind_params[':' . $id]))
    {
      $id = $orig_id . '_' . $i;
      $i++;
    }

    $this->bind_params[':' . $id] = $val;

    return $id;
  }

  /** @param array<string, mixed> $arr */
  public function bindParams(array $arr): bool
  {
    foreach ($arr as $key => $val) $this->bindParam($key, $val);
    return true;
  }

  public function unbindParams(): void
  {
    $this->bind_params = array();
  }

  /** @return QueryResult|false */
  public function query(string $sql)
  {
    $this->sql = $sql;
    $this->query_count++;
    $start = microtime(true);

    $stmt = $this->pdo->prepare($sql);
    if (!$stmt)
    {
      $this->error($sql, $this->pdo->errorInfo());
      $this->bind_params = array();
      return false;
    }

    $params = $this->bind_params;
    $this->bind_params = array();

    if (!$stmt->execute($params))
    {
      $this->error($sql, $stmt->errorInfo());
      return false;
    }

    $time = microtime(true) - $start;
    if ($time > 2)
    {
      app_log('slow_query.log', round($time, 3) . 's ' . preg_replace('/\s+/', ' ', $sql));
    }

    if (stripos(ltrim($sql), 'insert') === 0)
    {
      $this->last_id = $this->pdo->lastInsertId();
    }

    $this->affected_rows = $stmt->rowCount();

    return new QueryResult($stmt);
  }

  public function error(string $sql, array $info): void
  {
    $this->last_error = $info[2];
    app_log('sql_error.log', $info[2] . ' | ' . preg_replace('/\s+/', ' ', $sql));

    if (DEBUG)
    {
      echo '<pre class="sql_error">' . h($info[2]) . "\n" . h($sql) . '</pre>';
    }
  }

  /** @return list<array<string, mixed>> */
  public function queryResult(string $sql): array
  {
    $result = array();
    $res = $this->query($sql);
    if (!$res) return $result;

    while ($r = $res->fetch_assoc())
    {
      $result[] = $r;
    }
    return $result;
  }

  /** @return array<string, mixed>|null */
  public function queryOneResult(string $sql): ?array
  {
    $res = $this->query($sql);
    if (!$res) return null;

    $r = $res->fetch_assoc();
    if (!$r) return null;

    return $r;
  }

  /** @return mixed */
  public function queryValue(string $sql)
  {
    $r = $this->queryOneResult($sql);
    if (!$r) return null;
    return reset($r);
  }

  /** @param int|string $id */
  public function getById($id, string $table, string $id_name = 'id'): ?array
  {
    $bind = $this->bindParam($id_name, intval($id));
    return $this->queryOneResult("select * from " . $table . " where " . $id_name . " = :" . $bind . " limit 1");
  }

  public function getCount(string $table, array $where = array(), string $join = ''): int
  {
    $sql = "select count(*) as pocet from " . $table . " " . $join . " " . $this->getWhere($where);
    $r = $this->queryOneResult($sql);
    return (int)($r['pocet'] ?? 0);
  }

  /** @param array<int, string> $where */
  public function getWhere(array $where, bool $show_where = true, string $operator = 'and'): string
  {
    if (!count($where)) return '';

    $exit = $show_where ? ' where' : ' and';
    $operators = array('<>', '!=', '>=', '<=', '=', '<', '>');

    $i = 1;
    foreach ($where as $val)
    {
      $val_operator = '';
      foreach ($operators as $op)
      {
        if (strpos($val, $op) !== false)
        {
          $val_operator = $op;
          break;
        }
      }

      if ($val_operator && strpos($val, '(') === false && stripos($val, ' like ') === false)
      {
        $valarr = explode($val_operator, $val, 2);
        $val_id = trim($valarr[0]);
        $val_val = trim($valarr[1]);

        if (substr($val_val, 0, 1) == "'") $val_val = str_replace("'", '', $val_val);

        $bind = $this->bindParam(str_replace('.', '_', $val_id), $val_val);
        $val = $val_id . ' ' . $val_operator . ' :' . $bind;
      }

      if ($i != 1) $exit .= ' ' . $operator;
      $exit .= ' ' . $val;

      $i++;
    }

    return $exit;
  }

  /** @return array|string */
  public static function escape($val)
  {
    return db_escape($val);
  }

  /** @param array<string, mixed> $data
   *  @return array<string, string>
   */
  public function prepareData(array $data): array
  {
    $prepared = array();
    foreach ($data as $column => $value)
    {
      $prepared[$column] = "'" . $this->escape(trim((string)$value)) . "'";
    }
    return $prepared;
  }

  /** @param array<string, mixed> $data */
  /** @return string|false */
  public function insert(array $data, string $table)
  {
    $cols = array();
    $values = array();

    foreach ($data as $key => $val)
    {
      $cols[] = '`' . $key . '`';
      $values[] = ':' . $this->bindParam($key, $val);
    }

    $res = $this->query("insert into " . $table . " (" . implode(', ', $cols) . ") values (" . implode(', ', $values) . ")");
    if (!$res) return false;

    return $this->last_id;
  }

  /** @param array<string, mixed> $data */
  /** @return QueryResult|false */
  public function update(array $data, string $table, string $id_name)
  {
    $set = array();
    foreach ($data as $key => $val)
    {
      if ($key == $id_name) continue;
      $set[] = '`' . $key . '` = :' . $this->bindParam($key, $val);
    }

    $bind = $this->bindParam($id_name, $data[$id_name]);

    return $this->query("update " . $table . " set " . implode(', ', $set) . " where `" . $id_name . "` = :" . $bind);
  }

  /** @param int|string $id
   *  @return QueryResult|false
   */
  public function delete(string $table, string $id_name, $id)
  {
    return $this->query("delete from " . $table . " where " . $id_name . " = " . $id . " limit 1");
  }

  /** @return string|false|null */
  public function getId()
  {
    return $this->last_id;
  }

  public function getAffectedRows(): int
  {
    return $this->affected_rows;
  }

  public function getLastError(): ?string
  {
    return $this->last_error;
  }
}
