<?php
require_once '../../includes/config.php';
header('Content-Type: application/json');

// Auth guard for AJAX endpoints
if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthenticated']);
    exit;
}

$action = $_POST['action'] ?? $_GET['action'] ?? '';

try {
  switch ($action) {

    // ── Save / Update Stock In ───────────────────────────────
    case 'save':
      $id     = (int)($_POST['id'] ?? 0);
      $date   = $_POST['date']   ?? '';
      $shift  = in_array($_POST['shift'] ?? '', ['day','night']) ? $_POST['shift'] : 'day';
      $mfg_id = (int)($_POST['mfg_id'] ?? 0);
      $rows   = json_decode($_POST['rows'] ?? '[]', true);

      if (!$date || !$mfg_id) json_response(['success'=>false,'error'=>'Date and MFG are required'], 422);
      if (empty($rows)) json_response(['success'=>false,'error'=>'At least one product row required'], 422);

      $pdo = db();
      $pdo->beginTransaction();

      try {
        if ($id) {
          $pdo->prepare('UPDATE stock_in SET date=?,shift=?,mfg_id=?,updated_at=NOW() WHERE id=?')
              ->execute([$date, $shift, $mfg_id, $id]);
          $pdo->prepare('DELETE FROM stock_in_items WHERE stock_in_id=?')->execute([$id]);
        } else {
          $pdo->prepare('INSERT INTO stock_in (date, shift, mfg_id) VALUES (?,?,?)')
              ->execute([$date, $shift, $mfg_id]);
          $id = (int)$pdo->lastInsertId();
        }

        $stmt = $pdo->prepare('INSERT INTO stock_in_items
          (stock_in_id, row_type, product_id, group_id, qty, qty_uom_id, pkg, pkg_uom_id, sort_order)
          VALUES (?,?,?,?,?,?,?,?,?)');

        foreach ($rows as $i => $row) {
          $type       = $row['row_type'] ?? 'single';
          // Handle group_p1 and group_p2 types - store them as 'group' but with product_id set
          if ($type === 'group_p1' || $type === 'group_p2') {
              $type = 'group';
          }
          $product_id = (!empty($row['product_id'])) ? (int)$row['product_id'] : null;
          $group_id   = (!empty($row['group_id']))   ? (int)$row['group_id']   : null;
          $qty        = max(0, (float)($row['qty'] ?? 0));
          $qty_uom_id = !empty($row['qty_uom_id']) ? (int)$row['qty_uom_id'] : null;
          $pkg        = max(0, (float)($row['pkg'] ?? 0));
          $pkg_uom_id = !empty($row['pkg_uom_id']) ? (int)$row['pkg_uom_id'] : null;
          $stmt->execute([$id, $type, $product_id, $group_id, $qty, $qty_uom_id, $pkg, $pkg_uom_id, $i]);
        }

        $pdo->commit();
        json_response(['success' => true, 'id' => $id]);

      } catch (Exception $ex) {
        $pdo->rollBack();
        throw $ex;
      }
      break;

    // ── Delete ───────────────────────────────────────────────
    case 'delete':
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      db()->prepare('DELETE FROM stock_in WHERE id=?')->execute([$id]);
      json_response(['success' => true]);
      break;

    // ── List (Manager) ───────────────────────────────────────
    case 'list':
      $page    = max(1, (int)($_GET['page'] ?? 1));
      $perPage = 20;
      $search  = trim($_GET['search'] ?? '');
      $offset  = ($page - 1) * $perPage;

      $where  = '1=1';
      $params = [];
      if ($search) {
        $where    .= ' AND (s.date LIKE ? OR d.value LIKE ? OR s.id=?)';
        $like      = "%$search%";
        $params    = [$like, $like, is_numeric($search) ? (int)$search : 0];
      }

      $total = db()->prepare("SELECT COUNT(*) FROM stock_in s JOIN dropdown_values d ON s.mfg_id=d.id WHERE $where");
      $total->execute($params);
      $total = (int)$total->fetchColumn();

      $stmt = db()->prepare("
        SELECT s.id, s.date, s.shift, d.value AS mfg
        FROM stock_in s JOIN dropdown_values d ON s.mfg_id=d.id
        WHERE $where ORDER BY s.id DESC LIMIT $perPage OFFSET $offset");
      $stmt->execute($params);
      $rows = $stmt->fetchAll();

      // Aggregate totals per header
      foreach ($rows as &$row) {
        $items = db()->prepare('
          SELECT i.qty, qu.value AS qty_uom, i.pkg, pu.value AS pkg_uom
          FROM stock_in_items i
          LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
          LEFT JOIN dropdown_values pu ON i.pkg_uom_id=pu.id
          WHERE i.stock_in_id=?');
        $items->execute([$row['id']]);
        $qtyMap = []; $pkgMap = [];
        foreach ($items->fetchAll() as $item) {
          if ($item['qty'] > 0 && $item['qty_uom']) $qtyMap[$item['qty_uom']] = ($qtyMap[$item['qty_uom']] ?? 0) + $item['qty'];
          if ($item['pkg'] > 0 && $item['pkg_uom']) $pkgMap[$item['pkg_uom']] = ($pkgMap[$item['pkg_uom']] ?? 0) + $item['pkg'];
        }
        $row['total_qty'] = $qtyMap;
        $row['total_pkg'] = $pkgMap;
      }
      unset($row);

      json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
      break;

    // ── View single ──────────────────────────────────────────
    case 'view':
      $id = (int)($_GET['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'ID required'], 422);
      $header = db()->prepare('SELECT s.*,d.value AS mfg FROM stock_in s JOIN dropdown_values d ON s.mfg_id=d.id WHERE s.id=?');
      $header->execute([$id]);
      $header = $header->fetch();
      if (!$header) json_response(['success'=>false,'error'=>'Not found'], 404);
      $items = db()->prepare('
        SELECT i.*,
          p.value  AS product_name,
          qu.value AS qty_uom_name,
          pu.value AS pkg_uom_name,
          g.name   AS group_name
        FROM stock_in_items i
        LEFT JOIN dropdown_values p  ON i.product_id=p.id
        LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
        LEFT JOIN dropdown_values pu ON i.pkg_uom_id=pu.id
        LEFT JOIN group_products g   ON i.group_id=g.id
        WHERE i.stock_in_id=? ORDER BY i.sort_order,i.id');
      $items->execute([$id]);
      json_response(['success'=>true,'header'=>$header,'items'=>$items->fetchAll()]);
      break;

    default:
      json_response(['success'=>false,'error'=>'Unknown action'], 400);
  }
} catch (PDOException $e) {
  json_response(['success'=>false,'error'=>'DB Error: '.$e->getMessage()], 500);
}
