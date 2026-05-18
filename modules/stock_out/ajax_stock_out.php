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

        /* ── Auto Invoice number ─────────────────────────────── */
        case 'auto_invoice':
            json_response(['success' => true, 'invoice' => auto_invoice()]);
            break;

        /* ── Save / Update ───────────────────────────────────── */
        case 'save':
            $id           = (int)($_POST['id']           ?? 0);
            $date         = trim($_POST['date']          ?? '');
            $invoice      = trim($_POST['invoice']       ?? '');
            $invoice_auto = (int)($_POST['invoice_auto'] ?? 0);
            $company_id   = (int)($_POST['company_id']   ?? 0);
            $note         = trim($_POST['note']          ?? '');
            $rows         = json_decode($_POST['rows']   ?? '[]', true);

            if (!$date)       json_response(['success'=>false,'error'=>'Date is required'],          422);
            if (!$company_id) json_response(['success'=>false,'error'=>'Company is required'],       422);
            if (empty($rows)) json_response(['success'=>false,'error'=>'At least one product row required'], 422);

            /* Validate company exists */
            $chk = db()->prepare('SELECT id FROM companies WHERE id=?');
            $chk->execute([$company_id]);
            if (!$chk->fetch()) json_response(['success'=>false,'error'=>'Company not found'], 422);

            $pdo = db();
            $pdo->beginTransaction();
            try {
                if ($id) {
                    $pdo->prepare('UPDATE stock_out
                        SET date=?, invoice=?, invoice_auto=?, company_id=?, note=?, updated_at=NOW()
                        WHERE id=?')->execute([$date, $invoice, $invoice_auto, $company_id, $note, $id]);
                    $pdo->prepare('DELETE FROM stock_out_items WHERE stock_out_id=?')->execute([$id]);
                } else {
                    $pdo->prepare('INSERT INTO stock_out (date, invoice, invoice_auto, company_id, note)
                        VALUES (?,?,?,?,?)')->execute([$date, $invoice, $invoice_auto, $company_id, $note]);
                    $id = (int)$pdo->lastInsertId();
                }

                $stmt = $pdo->prepare('INSERT INTO stock_out_items
                    (stock_out_id, row_type, product_id, group_id, qty, qty_uom_id, pkg, pkg_uom_id, rate, amount, sort_order)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?)');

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
                    $rate       = max(0, (float)($row['rate'] ?? 0));
                    $amount     = max(0, (float)($row['amount'] ?? 0));
                    $stmt->execute([$id, $type, $product_id, $group_id, $qty, $qty_uom_id, $pkg, $pkg_uom_id, $rate, $amount, $i]);
                }

                $pdo->commit();
                
                // Add invoice to customer ledger
                try {
                    $total_amount = 0;
                    foreach ($rows as $row) {
                        $total_amount += max(0, (float)($row['amount'] ?? 0));
                    }
                    
                    $ledger_stmt = $pdo->prepare("
                        INSERT INTO customer_ledger 
                        (company_id, date, type, reference_id, reference_no, debit)
                        VALUES (?, ?, 'invoice', ?, ?, ?)
                    ");
                    $ledger_stmt->execute([$company_id, $date, $id, $invoice ?: 'INV-'.str_pad($id,6,'0',STR_PAD_LEFT), $total_amount]);
                    
                    // Recalculate balance for this company
                    $balance_stmt = $pdo->prepare("
                        SELECT id, debit, credit 
                        FROM customer_ledger 
                        WHERE company_id = ? 
                        ORDER BY date, id
                    ");
                    $balance_stmt->execute([$company_id]);
                    $transactions = $balance_stmt->fetchAll();
                    
                    $running_balance = 0;
                    $update_balance = $pdo->prepare("UPDATE customer_ledger SET balance = ? WHERE id = ?");
                    foreach ($transactions as $t) {
                        $running_balance += $t['debit'] - $t['credit'];
                        $update_balance->execute([$running_balance, $t['id']]);
                    }
                } catch (Exception $e) {
                    // Log error but don't fail the stock_out save
                    error_log("Ledger sync error: " . $e->getMessage());
                }
                
                json_response(['success'=>true, 'id'=>$id]);
            } catch (Exception $ex) {
                $pdo->rollBack();
                throw $ex;
            }
            break;

        /* ── Delete ──────────────────────────────────────────── */
        case 'delete':
            $id = (int)($_POST['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
            db()->prepare('DELETE FROM stock_out WHERE id=?')->execute([$id]);
            json_response(['success'=>true]);
            break;

        /* ── List (Manager table) ────────────────────────────── */
        case 'list':
            $page    = max(1, (int)($_GET['page']   ?? 1));
            $perPage = 20;
            $search  = trim($_GET['search'] ?? '');
            $offset  = ($page - 1) * $perPage;

            $where  = '1=1';
            $params = [];
            if ($search) {
                $where  .= ' AND (so.date LIKE ? OR so.invoice LIKE ? OR c.name LIKE ? OR so.id=?)';
                $like    = "%$search%";
                $params  = [$like, $like, $like, is_numeric($search) ? (int)$search : 0];
            }

            $total = db()->prepare(
                "SELECT COUNT(*) FROM stock_out so JOIN companies c ON so.company_id=c.id WHERE $where");
            $total->execute($params);
            $total = (int)$total->fetchColumn();

            $stmt = db()->prepare("
                SELECT so.id, so.date, so.invoice, so.invoice_auto, c.name AS company
                FROM stock_out so JOIN companies c ON so.company_id=c.id
                WHERE $where ORDER BY so.id DESC LIMIT $perPage OFFSET $offset");
            $stmt->execute($params);
            $rows = $stmt->fetchAll();

            /* Aggregate totals per header row */
            foreach ($rows as &$row) {
                $items = db()->prepare('
                    SELECT i.qty, qu.value AS qty_uom, i.pkg, pu.value AS pkg_uom
                    FROM stock_out_items i
                    LEFT JOIN dropdown_values qu ON i.qty_uom_id=qu.id
                    LEFT JOIN dropdown_values pu ON i.pkg_uom_id=pu.id
                    WHERE i.stock_out_id=?');
                $items->execute([$row['id']]);
                $qtyMap = []; $pkgMap = [];
                foreach ($items->fetchAll() as $item) {
                    if ($item['qty']>0 && $item['qty_uom'])
                        $qtyMap[$item['qty_uom']] = ($qtyMap[$item['qty_uom']] ?? 0) + $item['qty'];
                    if ($item['pkg']>0 && $item['pkg_uom'])
                        $pkgMap[$item['pkg_uom']] = ($pkgMap[$item['pkg_uom']] ?? 0) + $item['pkg'];
                }
                $row['total_qty'] = $qtyMap;
                $row['total_pkg'] = $pkgMap;
            }
            unset($row);

            json_response(['success'=>true,'rows'=>$rows,'total'=>$total,'page'=>$page,'per_page'=>$perPage]);
            break;

        /* ── View single record ──────────────────────────────── */
        case 'view':
            $id = (int)($_GET['id'] ?? 0);
            if (!$id) json_response(['success'=>false,'error'=>'ID required'], 422);

            $header = db()->prepare('
                SELECT so.*, c.name AS company, c.address AS company_address, c.mobile AS company_mobile
                FROM stock_out so JOIN companies c ON so.company_id=c.id WHERE so.id=?');
            $header->execute([$id]);
            $header = $header->fetch();
            if (!$header) json_response(['success'=>false,'error'=>'Not found'], 404);

            $items = db()->prepare('
                SELECT i.*,
                    p.value  AS product_name,
                    qu.value AS qty_uom_name,
                    pu.value AS pkg_uom_name,
                    g.name   AS group_name
                FROM stock_out_items i
                LEFT JOIN dropdown_values p  ON i.product_id  = p.id
                LEFT JOIN dropdown_values qu ON i.qty_uom_id  = qu.id
                LEFT JOIN dropdown_values pu ON i.pkg_uom_id  = pu.id
                LEFT JOIN group_products  g  ON i.group_id    = g.id
                WHERE i.stock_out_id=? ORDER BY i.sort_order, i.id');
            $items->execute([$id]);

            json_response(['success'=>true, 'header'=>$header, 'items'=>$items->fetchAll()]);
            break;

        default:
            json_response(['success'=>false,'error'=>'Unknown action'], 400);
    }
} catch (PDOException $e) {
    json_response(['success'=>false,'error'=>'DB Error: '.$e->getMessage()], 500);
}
