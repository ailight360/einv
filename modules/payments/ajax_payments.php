<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();

header('Content-Type: application/json');

$action = $_GET['action'] ?? '';

try {
    switch ($action) {
        case 'list_ledger':
            $input = json_decode(file_get_contents('php://input'), true);
            $company_id = $input['company_id'] ?? '';
            $type = $input['type'] ?? '';
            $from_date = $input['from_date'] ?? '';
            $to_date = $input['to_date'] ?? '';
            $page = (int)($input['page'] ?? 1);
            $per_page = (int)($input['per_page'] ?? 20);
            $offset = ($page - 1) * $per_page;
            
            $where = [];
            $params = [];
            
            if ($company_id) {
                $where[] = "cl.company_id = ?";
                $params[] = $company_id;
            }
            if ($type) {
                $where[] = "cl.type = ?";
                $params[] = $type;
            }
            if ($from_date) {
                $where[] = "cl.date >= ?";
                $params[] = $from_date;
            }
            if ($to_date) {
                $where[] = "cl.date <= ?";
                $params[] = $to_date;
            }
            
            $where_sql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
            
            // Get total count
            $count_sql = "SELECT COUNT(*) FROM customer_ledger cl $where_sql";
            $stmt = $pdo->prepare($count_sql);
            $stmt->execute($params);
            $total_records = $stmt->fetchColumn();
            $total_pages = ceil($total_records / $per_page);
            
            // Get ledger data with running balance
            $sql = "
                SELECT 
                    cl.*,
                    c.name as company_name,
                    @running_balance := @running_balance + cl.debit - cl.credit as balance
                FROM customer_ledger cl
                CROSS JOIN (SELECT @running_balance := 0) r
                LEFT JOIN companies c ON cl.company_id = c.id
                $where_sql
                ORDER BY cl.date, cl.id
                LIMIT $per_page OFFSET $offset
            ";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $ledger = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo json_encode([
                'ledger' => $ledger,
                'total_pages' => $total_pages,
                'current_page' => $page
            ]);
            break;
            
        case 'save_payment':
            $input = json_decode(file_get_contents('php://input'), true);
            
            $id = $input['id'] ?? '';
            $company_id = $input['company_id'];
            $date = $input['date'];
            $type = $input['type'];
            $amount = $input['amount'];
            $payment_method = $input['payment_method'] ?? 'cash';
            $cheque_no = $input['cheque_no'] ?? '';
            $bank_name = $input['bank_name'] ?? '';
            $remarks = $input['remarks'] ?? '';
            
            if (!$company_id || !$date || !$amount) {
                throw new Exception('Missing required fields');
            }
            
            $pdo->beginTransaction();
            
            if ($id) {
                // Update existing payment
                $stmt = $pdo->prepare("
                    UPDATE customer_ledger SET
                        company_id = ?,
                        date = ?,
                        type = ?,
                        credit = ?,
                        payment_method = ?,
                        cheque_no = ?,
                        bank_name = ?,
                        remarks = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $company_id, $date, $type, $amount,
                    $payment_method, $cheque_no, $bank_name, $remarks, $id
                ]);
                $payment_id = $id;
            } else {
                // Insert new payment
                $stmt = $pdo->prepare("
                    INSERT INTO customer_ledger 
                    (company_id, date, type, credit, payment_method, cheque_no, bank_name, remarks)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $company_id, $date, $type, $amount,
                    $payment_method, $cheque_no, $bank_name, $remarks
                ]);
                $payment_id = $pdo->lastInsertId();
            }
            
            // Recalculate balances for this company
            recalculate_balances($pdo, $company_id);
            
            $pdo->commit();
            
            echo json_encode(['success' => true, 'payment_id' => $payment_id]);
            break;
            
        case 'get_payment':
            $id = $_GET['id'] ?? 0;
            
            $stmt = $pdo->prepare("SELECT * FROM customer_ledger WHERE id = ?");
            $stmt->execute([$id]);
            $payment = $stmt->fetch(PDO::FETCH_ASSOC);
            
            echo json_encode(['payment' => $payment]);
            break;
            
        case 'delete_payment':
            $id = $_GET['id'] ?? 0;
            
            // Get company_id before deleting
            $stmt = $pdo->prepare("SELECT company_id FROM customer_ledger WHERE id = ?");
            $stmt->execute([$id]);
            $record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($record) {
                $pdo->prepare("DELETE FROM customer_ledger WHERE id = ?")->execute([$id]);
                recalculate_balances($pdo, $record['company_id']);
                
                echo json_encode(['success' => true]);
            } else {
                echo json_encode(['success' => false, 'message' => 'Payment not found']);
            }
            break;
            
        case 'generate_statement':
            $input = json_decode(file_get_contents('php://input'), true);
            $company_id = $input['company_id'];
            $from_date = $input['from_date'] ?? '';
            $to_date = $input['to_date'] ?? '';
            
            // Get company name
            $stmt = $pdo->prepare("SELECT name FROM companies WHERE id = ?");
            $stmt->execute([$company_id]);
            $company = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // Build where clause
            $where = ["cl.company_id = ?"];
            $params = [$company_id];
            
            if ($from_date) {
                $where[] = "cl.date >= ?";
                $params[] = $from_date;
            }
            if ($to_date) {
                $where[] = "cl.date <= ?";
                $params[] = $to_date;
            }
            
            $where_sql = 'WHERE ' . implode(' AND ', $where);
            
            // Get statement data with running balance
            $sql = "
                SELECT 
                    cl.*,
                    @running_balance := @running_balance + cl.debit - cl.credit as balance
                FROM customer_ledger cl
                CROSS JOIN (SELECT @running_balance := 0) r
                $where_sql
                ORDER BY cl.date, cl.id
            ";
            
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            // Calculate totals
            $total_debit = array_sum(array_column($transactions, 'debit'));
            $total_credit = array_sum(array_column($transactions, 'credit'));
            $closing_balance = end($transactions)['balance'] ?? 0;
            
            ob_start();
            ?>
            <div class="text-center mb-4">
                <h3>Party Statement of Account</h3>
                <h5><?= htmlspecialchars($company['name']) ?></h5>
                <?php if ($from_date || $to_date): ?>
                    <p>Period: <?= $from_date ?> to <?= $to_date ?></p>
                <?php endif; ?>
            </div>
            
            <table class="table table-bordered table-sm">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Type</th>
                        <th>Reference #</th>
                        <th>Remarks</th>
                        <th class="text-right">Debit</th>
                        <th class="text-right">Credit</th>
                        <th class="text-right">Balance</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $t): ?>
                    <tr>
                        <td><?= $t['date'] ?></td>
                        <td><?= strtoupper($t['type']) ?></td>
                        <td><?= $t['reference_no'] ?? '-' ?></td>
                        <td><?= $t['remarks'] ?? '-' ?></td>
                        <td class="text-right"><?= $t['debit'] > 0 ? number_format($t['debit'], 2) : '-' ?></td>
                        <td class="text-right"><?= $t['credit'] > 0 ? number_format($t['credit'], 2) : '-' ?></td>
                        <td class="text-right fw-bold"><?= number_format($t['balance'], 2) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
                <tfoot class="table-light">
                    <tr class="total-row">
                        <td colspan="4" class="text-end">Totals:</td>
                        <td class="text-right"><?= number_format($total_debit, 2) ?></td>
                        <td class="text-right"><?= number_format($total_credit, 2) ?></td>
                        <td class="text-right fw-bold"><?= number_format($closing_balance, 2) ?></td>
                    </tr>
                </tfoot>
            </table>
            
            <div class="mt-4">
                <p><strong>Note:</strong> Positive balance indicates amount receivable from customer.</p>
            </div>
            <?php
            $html = ob_get_clean();
            echo $html;
            break;
            
        case 'sync_invoice_to_ledger':
            // This is called when a stock_out is saved to add invoice to ledger
            $input = json_decode(file_get_contents('php://input'), true);
            $stock_out_id = $input['stock_out_id'];
            $company_id = $input['company_id'];
            $invoice_no = $input['invoice_no'];
            $amount = $input['amount'];
            $date = $input['date'];
            
            // Check if already exists
            $stmt = $pdo->prepare("SELECT id FROM customer_ledger WHERE reference_id = ? AND type = 'invoice'");
            $stmt->execute([$stock_out_id]);
            
            if (!$stmt->fetch()) {
                $stmt = $pdo->prepare("
                    INSERT INTO customer_ledger 
                    (company_id, date, type, reference_id, reference_no, debit)
                    VALUES (?, ?, 'invoice', ?, ?, ?)
                ");
                $stmt->execute([$company_id, $date, $stock_out_id, $invoice_no, $amount]);
                recalculate_balances($pdo, $company_id);
            }
            
            echo json_encode(['success' => true]);
            break;
            
        default:
            echo json_encode(['error' => 'Invalid action']);
    }
} catch (Exception $e) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}

function recalculate_balances($pdo, $company_id) {
    // Get all transactions for this company in order
    $stmt = $pdo->prepare("
        SELECT id, debit, credit 
        FROM customer_ledger 
        WHERE company_id = ? 
        ORDER BY date, id
    ");
    $stmt->execute([$company_id]);
    $transactions = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $running_balance = 0;
    $update_stmt = $pdo->prepare("UPDATE customer_ledger SET balance = ? WHERE id = ?");
    
    foreach ($transactions as $t) {
        $running_balance += $t['debit'] - $t['credit'];
        $update_stmt->execute([$running_balance, $t['id']]);
    }
}
?>
