<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';
requireLogin();

$page_title = "Payments & Collections";
$current_module = "payments";
include '../../includes/header.php';

// Get all companies for dropdown
$companies = $pdo->query("SELECT id, name FROM companies ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="container-fluid py-4">
    <div class="row mb-4">
        <div class="col-12">
            <div class="d-flex justify-content-between align-items-center">
                <h4 class="mb-0">💰 Payments & Collections</h4>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addPaymentModal">
                    ➕ Add Payment
                </button>
            </div>
        </div>
    </div>

    <!-- Filters -->
    <div class="card mb-4">
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Company</label>
                    <select class="form-select filter-select" id="filter_company">
                        <option value="">All Companies</option>
                        <?php foreach ($companies as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Transaction Type</label>
                    <select class="form-select filter-select" id="filter_type">
                        <option value="">All Types</option>
                        <option value="invoice">Invoices</option>
                        <option value="payment">Payments</option>
                        <option value="credit_note">Credit Notes</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">From Date</label>
                    <input type="date" class="form-control filter-select" id="filter_from_date">
                </div>
                <div class="col-md-3">
                    <label class="form-label">To Date</label>
                    <input type="date" class="form-control filter-select" id="filter_to_date">
                </div>
            </div>
        </div>
    </div>

    <!-- Ledger Table -->
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-hover" id="ledgerTable">
                    <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Company</th>
                            <th>Type</th>
                            <th>Reference #</th>
                            <th>Debit</th>
                            <th>Credit</th>
                            <th>Balance</th>
                            <th>Payment Method</th>
                            <th>Remarks</th>
                            <th>Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td colspan="9" class="text-center text-muted">Loading...</td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div id="pagination" class="mt-3"></div>
        </div>
    </div>

    <!-- Party Statements -->
    <div class="card mt-4">
        <div class="card-header bg-light">
            <h5 class="mb-0">📊 Party Statements</h5>
        </div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-4">
                    <label class="form-label">Select Company</label>
                    <select class="form-select" id="statement_company">
                        <option value="">-- Select Company --</option>
                        <?php foreach ($companies as $c): ?>
                            <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">From Date</label>
                    <input type="date" class="form-control" id="statement_from_date">
                </div>
                <div class="col-md-3">
                    <label class="form-label">To Date</label>
                    <input type="date" class="form-control" id="statement_to_date">
                </div>
                <div class="col-md-2 d-flex align-items-end">
                    <button class="btn btn-success w-100" onclick="generateStatement()">
                        📄 Generate Statement
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Payment Modal -->
<div class="modal fade" id="addPaymentModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">➕ Add Payment / Collection</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <form id="paymentForm">
                    <input type="hidden" id="payment_id" name="payment_id">
                    
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Company <span class="text-danger">*</span></label>
                            <select class="form-select" id="payment_company" name="company_id" required>
                                <option value="">-- Select Company --</option>
                                <?php foreach ($companies as $c): ?>
                                    <option value="<?= $c['id'] ?>"><?= htmlspecialchars($c['name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Date <span class="text-danger">*</span></label>
                            <input type="date" class="form-control" id="payment_date" name="date" required value="<?= date('Y-m-d') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Transaction Type <span class="text-danger">*</span></label>
                            <select class="form-select" id="payment_type" name="type" required onchange="togglePaymentFields()">
                                <option value="payment">Payment Received</option>
                                <option value="credit_note">Credit Note</option>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Amount <span class="text-danger">*</span></label>
                            <input type="number" step="0.01" class="form-control" id="payment_amount" name="amount" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Payment Method</label>
                            <select class="form-select" id="payment_method" name="payment_method">
                                <option value="cash">Cash</option>
                                <option value="bank_transfer">Bank Transfer</option>
                                <option value="cheque">Cheque</option>
                                <option value="online">Online Payment</option>
                                <option value="other">Other</option>
                            </select>
                        </div>
                        <div class="col-md-6" id="cheque_field" style="display:none;">
                            <label class="form-label">Cheque Number</label>
                            <input type="text" class="form-control" id="payment_cheque_no" name="cheque_no">
                        </div>
                        <div class="col-md-6" id="bank_field" style="display:none;">
                            <label class="form-label">Bank Name</label>
                            <input type="text" class="form-control" id="payment_bank_name" name="bank_name">
                        </div>
                        <div class="col-md-12">
                            <label class="form-label">Remarks / Note</label>
                            <textarea class="form-control" id="payment_remarks" name="remarks" rows="2"></textarea>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary" onclick="savePayment()">💾 Save Payment</button>
            </div>
        </div>
    </div>
</div>

<!-- View Statement Modal -->
<div class="modal fade" id="statementModal" tabindex="-1">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">📊 Party Statement</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="statementContent">
                <!-- Statement content will be loaded here -->
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="printStatement()">🖨 Print Statement</button>
            </div>
        </div>
    </div>
</div>

<script>
let currentPage = 1;
const itemsPerPage = 20;

// Load ledger data
function loadLedger(page = 1) {
    currentPage = page;
    const filters = {
        company_id: document.getElementById('filter_company').value,
        type: document.getElementById('filter_type').value,
        from_date: document.getElementById('filter_from_date').value,
        to_date: document.getElementById('filter_to_date').value,
        page: page,
        per_page: itemsPerPage
    };

    fetch('ajax_payments.php?action=list_ledger', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(filters)
    })
    .then(r => r.json())
    .then(data => {
        const tbody = document.querySelector('#ledgerTable tbody');
        if (data.ledger.length === 0) {
            tbody.innerHTML = '<tr><td colspan="9" class="text-center text-muted">No records found</td></tr>';
        } else {
            tbody.innerHTML = data.ledger.map(row => `
                <tr>
                    <td>${row.date}</td>
                    <td>${row.company_name || ''}</td>
                    <td><span class="badge ${row.type === 'payment' ? 'bg-success' : row.type === 'invoice' ? 'bg-primary' : 'bg-warning'}">${row.type.toUpperCase()}</span></td>
                    <td>${row.reference_no || '-'}</td>
                    <td class="text-end">${row.debit > 0 ? formatMoney(row.debit) : '-'}</td>
                    <td class="text-end">${row.credit > 0 ? formatMoney(row.credit) : '-'}</td>
                    <td class="text-end fw-bold">${formatMoney(row.balance)}</td>
                    <td>${row.payment_method || '-'}</td>
                    <td>${row.remarks || '-'}</td>
                    <td>
                        ${row.type === 'payment' ? `
                            <button class="btn btn-sm btn-outline-primary" onclick="editPayment(${row.id})">✏️</button>
                            <button class="btn btn-sm btn-outline-danger" onclick="deletePayment(${row.id})">🗑️</button>
                        ` : '-'}
                    </td>
                </tr>
            `).join('');
        }
        
        // Update pagination
        if (data.total_pages > 1) {
            let paginationHTML = '<nav><ul class="pagination justify-content-center">';
            if (page > 1) {
                paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadLedger(${page-1});return false;">Previous</a></li>`;
            }
            for (let i = 1; i <= data.total_pages; i++) {
                paginationHTML += `<li class="page-item ${i === page ? 'active' : ''}"><a class="page-link" href="#" onclick="loadLedger(${i});return false;">${i}</a></li>`;
            }
            if (page < data.total_pages) {
                paginationHTML += `<li class="page-item"><a class="page-link" href="#" onclick="loadLedger(${page+1});return false;">Next</a></li>`;
            }
            paginationHTML += '</ul></nav>';
            document.getElementById('pagination').innerHTML = paginationHTML;
        } else {
            document.getElementById('pagination').innerHTML = '';
        }
    });
}

// Toggle payment fields based on method
document.getElementById('payment_method')?.addEventListener('change', function() {
    const chequeField = document.getElementById('cheque_field');
    const bankField = document.getElementById('bank_field');
    
    if (this.value === 'cheque') {
        chequeField.style.display = 'block';
        bankField.style.display = 'block';
    } else if (this.value === 'bank_transfer' || this.value === 'online') {
        chequeField.style.display = 'none';
        bankField.style.display = 'block';
    } else {
        chequeField.style.display = 'none';
        bankField.style.display = 'none';
    }
});

function togglePaymentFields() {
    // Additional logic if needed
}

// Save payment
function savePayment() {
    const formData = {
        id: document.getElementById('payment_id').value,
        company_id: document.getElementById('payment_company').value,
        date: document.getElementById('payment_date').value,
        type: document.getElementById('payment_type').value,
        amount: document.getElementById('payment_amount').value,
        payment_method: document.getElementById('payment_method').value,
        cheque_no: document.getElementById('payment_cheque_no').value,
        bank_name: document.getElementById('payment_bank_name').value,
        remarks: document.getElementById('payment_remarks').value
    };

    if (!formData.company_id || !formData.amount) {
        alert('Please fill in all required fields');
        return;
    }

    fetch('ajax_payments.php?action=save_payment', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify(formData)
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Payment saved successfully!');
            bootstrap.Modal.getInstance(document.getElementById('addPaymentModal')).hide();
            document.getElementById('paymentForm').reset();
            document.getElementById('payment_id').value = '';
            loadLedger();
        } else {
            alert('Error: ' + data.message);
        }
    });
}

// Edit payment
function editPayment(id) {
    fetch(`ajax_payments.php?action=get_payment&id=${id}`)
    .then(r => r.json())
    .then(data => {
        if (data.payment) {
            const p = data.payment;
            document.getElementById('payment_id').value = p.id;
            document.getElementById('payment_company').value = p.company_id;
            document.getElementById('payment_date').value = p.date;
            document.getElementById('payment_type').value = p.type;
            document.getElementById('payment_amount').value = p.credit;
            document.getElementById('payment_method').value = p.payment_method || 'cash';
            document.getElementById('payment_cheque_no').value = p.cheque_no || '';
            document.getElementById('payment_bank_name').value = p.bank_name || '';
            document.getElementById('payment_remarks').value = p.remarks || '';
            
            // Trigger change event to show/hide fields
            document.getElementById('payment_method').dispatchEvent(new Event('change'));
            
            new bootstrap.Modal(document.getElementById('addPaymentModal')).show();
        }
    });
}

// Delete payment
function deletePayment(id) {
    if (!confirm('Are you sure you want to delete this payment?')) return;
    
    fetch(`ajax_payments.php?action=delete_payment&id=${id}`, {
        method: 'POST'
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert('Payment deleted successfully!');
            loadLedger();
        } else {
            alert('Error: ' + data.message);
        }
    });
}

// Generate statement
function generateStatement() {
    const companyId = document.getElementById('statement_company').value;
    const fromDate = document.getElementById('statement_from_date').value;
    const toDate = document.getElementById('statement_to_date').value;
    
    if (!companyId) {
        alert('Please select a company');
        return;
    }
    
    fetch('ajax_payments.php?action=generate_statement', {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({
            company_id: companyId,
            from_date: fromDate,
            to_date: toDate
        })
    })
    .then(r => r.text())
    .then(html => {
        document.getElementById('statementContent').innerHTML = html;
        new bootstrap.Modal(document.getElementById('statementModal')).show();
    });
}

// Print statement
function printStatement() {
    const content = document.getElementById('statementContent').innerHTML;
    const printWindow = window.open('', '', 'width=800,height=600');
    printWindow.document.write(`
        <!DOCTYPE html>
        <html>
        <head>
            <title>Party Statement</title>
            <style>
                body { font-family: Arial, sans-serif; padding: 20px; }
                table { width: 100%; border-collapse: collapse; margin-top: 20px; }
                th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
                th { background-color: #f5f5f5; }
                .text-right { text-align: right; }
                .total-row { font-weight: bold; background-color: #e9ecef; }
            </style>
        </head>
        <body>
            ${content}
            <script>window.onload = function() { window.print(); }</script>
        </body>
        </html>
    `);
    printWindow.document.close();
}

// Format money
function formatMoney(amount) {
    return parseFloat(amount).toFixed(2).replace(/\d(?=(\d{3})+\.)/g, '$&,');
}

// Filter change handlers
document.querySelectorAll('.filter-select').forEach(el => {
    el.addEventListener('change', () => loadLedger(1));
});

// Initialize
loadLedger();
</script>

<?php include '../../includes/footer.php'; ?>
