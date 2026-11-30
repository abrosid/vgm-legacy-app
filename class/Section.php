<?php

class Section
{
  public ?string $name = null;
  public string $table;
  public string $table_id = 'id';
  public array $cols = array();
  public array $filters = array();
  public array $search_items = array();
  public bool $search_fulltext = false;
  public array $sql_where = array();
  public array $sql_join = array();
  public Database $db;
  public string $item_name = 'záznamů';
  public int $limit;
  public array $select_items = array();
  /** @var callable|null */
  public $row_function = null;
  public string $detail_url = '';
  public string $export_url = '';
  public string $search_value = '';
  public string $sort = '';
  public string $sort_dir = 'asc';
  public string $default_sort = '';
  public string $default_sort_dir = 'asc';
  public int $page = 1;
  public int $total = 0;
  public float $pages = 0;

  public function __construct(?string $name = null)
  {
    global $db;

    $this->db = $db;
    $this->name = $name;
    $this->item_name = 'záznamů';
    $this->limit = LIST_LIMIT;
    $this->select_items = array();
    $this->row_function = null;
    $this->detail_url = '';
    $this->export_url = '';
    $this->search_value = '';
    $this->sort = '';
    $this->sort_dir = 'asc';
    $this->default_sort = '';
    $this->default_sort_dir = 'asc';

    $this->page = intval(get_param('page', 1));
    if ($this->page < 1) $this->page = 1;
  }

  public function setItemName(string $name): void { $this->item_name = $name; }
  public function setTable(string $table): void { $this->table = $table; }
  public function setTableId(string $id): void { $this->table_id = $id; }
  public function setLimit(int $limit): void { $this->limit = $limit; }
  public function setDetailUrl(string $url): void { $this->detail_url = $url; }
  public function setExportUrl(string $url): void { $this->export_url = $url; }
  public function addSelect(string $item): void { $this->select_items[] = $item; }
  public function addJoin(string $sql): void { $this->sql_join[] = $sql; }
  public function addSQLWhereString(string $sql): void { $this->sql_where[] = $sql; }
  public function setRowShowFunction(callable $fn): void { $this->row_function = $fn; }

  /*
  *   SLOUPCE
  */
  public function addCol(string $title, float $width = 0, string $sort = '', string $type = 'string', bool $sortable = true): void
  {
    $col = array();
    $col['title'] = $title;
    $col['width'] = $width;
    $col['sort'] = $sort;
    $col['type'] = $type;
    $col['sortable'] = (bool)$sortable;

    $this->cols[$sort] = $col;
  }

  public function removeCol(string $sort): void
  {
    unset($this->cols[$sort]);
  }

  /*
  *   FILTRY
  */
  public function addFilter(string $id, string $title, string $type = 'text', string $sql = '', array $options = array()): void
  {
    $filter = array();
    $filter['id'] = $id;
    $filter['title'] = $title;
    $filter['type'] = $type;
    $filter['sql'] = $sql;
    $filter['options'] = $options;
    $filter['value'] = trim((string)get_param('f_' . $id));

    $this->filters[$id] = $filter;
  }

  public function getFilterValue(string $id): string
  {
    if (!isset($this->filters[$id])) return '';
    return $this->filters[$id]['value'];
  }

  public function hasFilter(string $id): bool
  {
    return strlen($this->getFilterValue($id)) > 0;
  }

  public function setSearch(array $items, ?string $value): void
  {
    $this->search_items = $items;
    $this->search_value = trim((string)$value);
    $this->search_fulltext = false;
  }

  public function setFulltextSearch(array $items, ?string $value): void
  {
    $this->search_items = $items;
    $this->search_value = trim((string)$value);
    $this->search_fulltext = true;
  }

  public function setSortBy(string $sort, string $dir = 'asc'): void
  {
    $this->default_sort = $sort;
    $this->default_sort_dir = $dir;
  }

  /*
  *   SQL
  */
  public function getWhereArray(): array
  {
    $where = $this->sql_where;

    foreach ($this->filters as $f)
    {
      if ($f['value'] === '' || !$f['sql']) continue;
      $where[] = str_replace('{value}', $f['value'], $f['sql']);
    }

    if ($this->search_value != '' && count($this->search_items))
    {
      if ($this->search_fulltext)
      {
        $tokens = preg_split('/[^\p{L}\p{N}]+/u', $this->search_value, -1, PREG_SPLIT_NO_EMPTY);
        $conditions = array();
        $fulltext_tokens = array();

        if ($tokens === false || !count($tokens))
        {
          $where[] = '0 = 1';
        }
        else
        {
          foreach ($tokens as $token)
          {
            if (mb_strlen($token, 'UTF-8') >= 3)
            {
              $fulltext_tokens[] = '+' . $token . '*';
            }
            else
            {
              $bind = $this->db->bindParam('search_short', '%' . $token . '%');
              $short_parts = array();
              foreach ($this->search_items as $item)
              {
                $short_parts[] = $item . ' like :' . $bind;
              }
              $conditions[] = '(' . implode(' or ', $short_parts) . ')';
            }
          }
        }

        if (count($fulltext_tokens))
        {
          $fields = implode(', ', $this->search_items);
          $bind = $this->db->bindParam('search_fulltext', implode(' ', $fulltext_tokens));
          $conditions[] = 'match (' . $fields . ') against (:' . $bind . ' in boolean mode)';
        }

        if (count($conditions)) $where[] = '(' . implode(' and ', $conditions) . ')';
      }
      else
      {
        $parts = array();
        foreach ($this->search_items as $item)
        {
          $parts[] = $item . " like '%" . $this->search_value . "%'";
        }
        $where[] = '(' . implode(' or ', $parts) . ')';
      }
    }

    return $where;
  }

  public function getWhere(): string
  {
    return $this->db->getWhere($this->getWhereArray());
  }

  public function getJoin(): string
  {
    return implode("\n", $this->sql_join);
  }

  public function getSelect(): string
  {
    if (!count($this->select_items)) return '*';
    return implode(', ', $this->select_items);
  }

  public function getOrder(): string
  {
    $sort = get_param('sort', '');
    $sort = is_string($sort) ? $sort : '';
    $dir = strtolower((string)get_param('dir', '')) == 'desc' ? 'desc' : 'asc';

    if ($sort && isset($this->cols[$sort]) && $this->cols[$sort]['sortable'])
    {
      $this->sort = $sort;
      $this->sort_dir = $dir;
      return ' order by ' . $sort . ' ' . $dir;
    }

    if ($this->default_sort) return ' order by ' . $this->default_sort . ' ' . $this->default_sort_dir;

    return '';
  }

  public function getCount(): int
  {
    $sql = "select count(*) as pocet from " . $this->table . " " . $this->getJoin() . " " . $this->getWhere();

    $r = $this->db->queryOneResult($sql);
    if (!$r) return 0;

    return (int)$r['pocet'];
  }

  /** @return array|false */
  public function getRows(bool $use_paging = true)
  {
    $sql = "select " . $this->getSelect() . "
      from " . $this->table . "
      " . $this->getJoin() . "
      " . $this->getWhere() . "
      " . $this->getOrder();

    if ($use_paging) $sql .= " limit " . (($this->page - 1) * $this->limit) . ", " . $this->limit;
    elseif ($this->limit) $sql .= " limit " . $this->limit;

    $res = $this->db->query($sql);
    if (!$res) return false;

    $rows = array();
    while ($r = $res->fetch_assoc())
    {
      if ($this->row_function)
      {
        $fn = $this->row_function;
        $r = $fn($r, $this);
      }
      $rows[] = $r;
    }

    return $rows;
  }

  /*
  *   VYPIS
  */
  public function show(): void
  {
    $this->total = $this->getCount();
    $this->pages = ceil($this->total / $this->limit);

    $rows = $this->getRows();

    echo $this->showFilters();
    echo $this->showInfo();

    if (!$rows)
    {
      echo '<p class="empty">Nebyly nalezeny žádné ' . $this->item_name . '.</p>';
      return;
    }

    echo $this->showTable($rows);
    echo $this->showPagination();
  }

  public function showFilters(): string
  {
    $html = '<form method="get" action="index.php" class="filters">';
    $html .= '<input type="hidden" name="url" value="' . h(get_param('url')) . '">';

    foreach ($this->filters as $f)
    {
      $html .= '<label>' . $f['title'] . ' ';
      if ($f['type'] == 'select')
      {
        $html .= '<select name="f_' . $f['id'] . '"><option value="">– vše –</option>' . select_options($f['options'], $f['value']) . '</select>';
      }
      else
      {
        $attr = $f['type'] == 'autocomplete' ? ' data-autocomplete="' . $f['id'] . '" autocomplete="off"' : '';
        $html .= '<input type="text" name="f_' . $f['id'] . '" value="' . $f['value'] . '"' . $attr . '>';
      }
      $html .= '</label> ';
    }

    if (count($this->search_items))
    {
      $html .= '<label>Hledat <input type="text" name="search" value="' . $this->search_value . '" placeholder="jméno, příjmení nebo IČO"></label> ';
    }

    $html .= '<button type="submit">Filtrovat</button> ';
    $html .= '<a href="' . url(array('url' => get_param('url'))) . '" class="reset">zrušit filtr</a>';

    if ($this->export_url)
    {
      $html .= ' <a href="' . $this->getExportLink() . '" class="button export">Export do CSV</a>';
    }

    $html .= '</form>';

    return $html;
  }

  public function getExportLink(): string
  {
    $params = $_GET;
    unset($params['url'], $params['page'], $params['sort'], $params['dir']);
    if (!count($params)) return $this->export_url;
    return $this->export_url . '&amp;' . h(http_build_query($params));
  }

  public function showInfo(): string
  {
    $html = '<div class="section_info">Nalezeno <b>' . number_format($this->total, 0, ',', ' ') . '</b> ' . $this->item_name;
    if ($this->search_value != '') $html .= ' pro hledaný výraz „<b>' . $this->search_value . '</b>“';
    if ($this->pages > 1) $html .= ', strana ' . $this->page . ' z ' . number_format($this->pages, 0, ',', ' ');
    $html .= '</div>';

    return $html;
  }

  public function showTable(array $rows): string
  {
    $html = '<table class="list"><thead><tr>';

    foreach ($this->cols as $key => $col)
    {
      $style = $col['width'] ? ' style="width: ' . $col['width'] . '%"' : '';
      if ($col['sortable'])
      {
        $dir = ($this->sort == $key && $this->sort_dir == 'asc') ? 'desc' : 'asc';
        $arrow = '';
        if ($this->sort == $key) $arrow = $this->sort_dir == 'asc' ? ' ▲' : ' ▼';
        $html .= '<th' . $style . '><a href="' . url(array('sort' => $key, 'dir' => $dir, 'page' => null), true) . '">' . $col['title'] . $arrow . '</a></th>';
      }
      else
      {
        $html .= '<th' . $style . '>' . $col['title'] . '</th>';
      }
    }

    $html .= '</tr></thead><tbody>';

    foreach ($rows as $r)
    {
      $html .= '<tr' . (isset($r['_class']) ? ' class="' . $r['_class'] . '"' : '') . '>';
      foreach ($this->cols as $key => $col)
      {
        $html .= '<td class="col_' . $col['type'] . '">' . $this->formatCell($key, $col, $r) . '</td>';
      }
      $html .= '</tr>';
    }

    $html .= '</tbody></table>';

    return $html;
  }

  public function formatCell(string $key, array $col, array $r): string
  {
    $field = $key;
    if (strpos($field, '.') !== false)
    {
      $parts = explode('.', $field);
      $field = end($parts);
    }

    $val = isset($r[$field]) ? $r[$field] : null;

    switch ($col['type'])
    {
      case 'html':
        return (string)$val;
      case 'date':
        return format_date($val);
      case 'datetime':
        return format_datetime($val);
      case 'int':
        return number_format((float)$val, 0, ',', ' ');
      case 'area':
        return format_area($val);
      case 'link':
        return '<a href="' . $this->detail_url . $r[$this->table_id] . '">' . h($val) . '</a>';
      default:
        return h($val);
    }
  }

  public function showPagination(): string
  {
    if ($this->pages <= 1) return '';

    $html = '<div class="pagination">';

    if ($this->page > 1) $html .= '<a href="' . url(array('page' => $this->page - 1), true) . '">‹ předchozí</a> ';

    $from = max(1, $this->page - 4);
    $to = min($this->pages, $this->page + 4);

    if ($from > 1) $html .= '<a href="' . url(array('page' => 1), true) . '">1</a> … ';

    for ($i = $from; $i <= $to; $i++)
    {
      if ($i == $this->page) $html .= '<b>' . $i . '</b> ';
      else $html .= '<a href="' . url(array('page' => $i), true) . '">' . $i . '</a> ';
    }

    if ($to < $this->pages) $html .= '… <a href="' . url(array('page' => $this->pages), true) . '">' . $this->pages . '</a> ';

    if ($this->page < $this->pages) $html .= '<a href="' . url(array('page' => $this->page + 1), true) . '">další ›</a>';

    $html .= '</div>';

    return $html;
  }
}
