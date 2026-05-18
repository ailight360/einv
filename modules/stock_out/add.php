<?php
require_once '../../includes/config.php';
require_once '../../includes/auth.php';  // auth before any DB work
require_once '../../includes/header.php';

$editId   = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;
$editData = null;
$editItems= [];

if ($editId) {
    $editData = db()->prepare('
        SELECT so.*, c.name AS company_name
        FROM stock_out so
        JOIN companies c ON so.company_id = c.id
        WHERE so.id = ?');
    $editData->execute([$editId]);
    $editData = $editData->fetch();
    if (!$editData) { header('Location: index.php'); exit; }

    $editItems = db()->prepare('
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
        WHERE i.stock_out_id = ?
        ORDER BY i.sort_order, i.id');
    $editItems->execute([$editId]);
    $editItems = $editItems->fetchAll();
}

$products  = get_dropdown('product');
$qtyUoms   = get_dropdown('qty_uom');
$pkgUoms   = get_dropdown('pkg_uom');

// Get default UOM IDs for auto-selection
$defaultUoms = get_default_uom_values();
$defaultQtyUomId = get_uom_id_by_value('qty_uom', $defaultUoms['qty_uom']);
$defaultPkgUomId = get_uom_id_by_value('pkg_uom', $defaultUoms['pkg_uom']);

$companies = db()->query('SELECT id, name FROM companies ORDER BY name')->fetchAll();
$groups    = db()->query('
    SELECT g.*, p1.value AS p1, p2.value AS p2, 
           p1.id AS p1_id, p2.id AS p2_id
    FROM group_products g
    JOIN dropdown_values p1 ON g.product1_id = p1.id
    JOIN dropdown_values p2 ON g.product2_id = p2.id
    ORDER BY g.name')->fetchAll();

$pageTitle = $editId ? 'Edit Stock Out #'.$editId : 'New Stock Out';
include_layout_header($pageTitle, 'stock_out');

/* ── helper: build <option> list ── */
function so_opts(array $items, $sel = 0, string $labelKey = 'value'): string {
    $h = '<option value="">— Select —</option>';
    foreach ($items as $i) {
        $s  = ($i['id'] == $sel) ? ' selected' : '';
        $lbl = htmlspecialchars($i[$labelKey] ?? $i['name'] ?? '');
        $h  .= "<option value=\"{$i['id']}\"{$s}>{$lbl}</option>";
    }
    return $h;
}
?>

<div class="card">
    <div class="card-header">
        <span class="card-title"><?= $pageTitle ?></span>
        <a href="index.php" class="btn btn-ghost btn-sm">← Back</a>
    </div>

    <form id="stockOutForm">
        <input type="hidden" name="id" value="<?= $editId ?>">

        <!-- ── Header fields ───────────────────────────────────── -->
        <div class="grid-4" style="margin-bottom:18px">
            <div class="form-group">
                <label class="form-label">Date *</label>
                <input type="date" name="date" class="form-control" required
                       value="<?= $editData['date'] ?? date('Y-m-d') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Invoice #</label>
                <input type="text" name="invoice" id="invoiceField" class="form-control"
                       placeholder="e.g. INV-000001"
                       value="<?= htmlspecialchars($editData['invoice'] ?? '') ?>"
                       <?= (!empty($editData['invoice_auto'])) ? 'readonly' : '' ?>>
            </div>
            <div class="form-group" style="justify-content:flex-end">
                <label class="form-label">&nbsp;</label>
                <label class="check-row">
                    <input type="checkbox" id="autoInvoice"
                           <?= (!empty($editData['invoice_auto'])) ? 'checked' : '' ?>>
                    Auto Invoice #
                </label>
            </div>
            <div class="form-group">
                <label class="form-label">Company *</label>
                <select name="company_id" class="form-control" required>
                    <?= so_opts($companies, $editData['company_id'] ?? 0, 'name') ?>
                </select>
            </div>
        </div>

        <div class="section-sep"></div>

        <!-- ── Product rows ────────────────────────────────────── -->
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:10px">
            <h3 style="font-size:13px;font-weight:600;color:var(--text-2)">Product Lines</h3>
            <div class="add-row-btns">
                <button type="button" class="btn btn-ghost btn-sm" id="addSingleRow">
                    <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Single Product
                </button>
                <button type="button" class="btn btn-ghost btn-sm" id="addGroupRow">
                    <svg viewBox="0 0 24 24"><line x1="12" y1="5" x2="12" y2="19"/><line x1="5" y1="12" x2="19" y2="12"/></svg>
                    Group Product
                </button>
            </div>
        </div>

        <div class="product-rows" id="productRows">
            <?php if ($editItems): ?>
                <?php foreach ($editItems as $item): ?>
                    <?php echo $item['row_type'] === 'group'
                        ? soGroupRowHtml($groups,   $qtyUoms, $pkgUoms, $item)
                        : soSingleRowHtml($products, $qtyUoms, $pkgUoms, $item); ?>
                <?php endforeach; ?>
            <?php else: ?>
                <?= soSingleRowHtml($products, $qtyUoms, $pkgUoms) ?>
            <?php endif; ?>
        </div>

        <!-- ── Totals bar ───────────────────────────────────────── -->
        <div class="totals-bar" style="margin-bottom:18px">
            <span class="total-label">Total Qty:</span>
            <div id="totalQty" style="display:flex;gap:12px;flex-wrap:wrap"></div>
            <span class="total-label" style="margin-left:12px">Total Pkg:</span>
            <div id="totalPkg" style="display:flex;gap:12px;flex-wrap:wrap"></div>
        </div>

        <!-- ── Note (before totals, above save) ─────────────────── -->
        <div class="form-group" style="margin-bottom:18px">
            <label class="form-label">Note / Remarks</label>
            <textarea name="note" class="form-control" rows="3"
                      placeholder="Additional notes, instructions, or delivery details…"><?= htmlspecialchars($editData['note'] ?? '') ?></textarea>
        </div>

        <!-- ── Actions ──────────────────────────────────────────── -->
        <div style="display:flex;gap:10px">
            <button type="submit" class="btn btn-primary" id="saveBtn">
                <svg viewBox="0 0 24 24"><path d="M19 21H5a2 2 0 01-2-2V5a2 2 0 012-2h11l5 5v11a2 2 0 01-2 2z"/><polyline points="17 21 17 13 7 13 7 21"/><polyline points="7 3 7 8 15 8"/></svg>
                <?= $editId ? 'Update' : 'Save' ?>
            </button>
            <button type="button" class="btn btn-ghost" id="clearBtn">Clear</button>
        </div>
    </form>
</div>

<?php
/* ── PHP row-builder helpers ────────────────────────────────── */
function soSingleRowHtml(array $products, array $qtyUoms, array $pkgUoms, array $d = [], $defaultQtyUomId = null, $defaultPkgUomId = null): string {
    $pid  = $d['product_id']  ?? 0;
    $qty  = $d['qty']         ?? '';
    $qid  = $d['qty_uom_id']  ?? 0;
    $pkg  = $d['pkg']         ?? '';
    $puid = $d['pkg_uom_id']  ?? 0;
    $rate = $d['rate']        ?? '';
    $amount = $d['amount']    ?? '';
    
    // Use default UOM IDs if not editing (no existing value)
    if (!$qid && $defaultQtyUomId) $qid = $defaultQtyUomId;
    if (!$puid && $defaultPkgUomId) $puid = $defaultPkgUomId;
    
    ob_start(); ?>
    <div class="product-row" data-type="single">
        <div class="product-row-type">
            <svg style="width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg>
            Single Product
        </div>
        <div class="row-actions">
            <button type="button" class="btn btn-xs btn-ghost btn-clone-row" title="Clone">⧉</button>
            <button type="button" class="btn btn-xs btn-danger btn-delete-row" title="Delete">✕</button>
        </div>
        <div class="product-row-grid">
            <div class="form-group">
                <label class="form-label">Product *</label>
                <select name="rows[][product_id]" class="form-control" required>
                    <option value="">— Select Product —</option>
                    <?php foreach ($products as $p): ?>
                        <option value="<?= $p['id'] ?>" <?= $p['id']==$pid?'selected':'' ?>><?= htmlspecialchars($p['value']) ?></option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" name="rows[][row_type]" value="single">
            </div>
            <div class="form-group">
                <label class="form-label">Qty</label>
                <input type="number" name="rows[][qty]" class="form-control qty-input" min="0" step="0.001" value="<?= $qty ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Qty Unit</label>
                <select name="rows[][qty_uom_id]" class="form-control qty-uom-select">
                    <option value="">—</option>
                    <?php foreach ($qtyUoms as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $u['id']==$qid?'selected':'' ?>><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Pkg</label>
                <input type="number" name="rows[][pkg]" class="form-control pkg-input" min="0" step="0.001" value="<?= $pkg ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Pkg Unit</label>
                <select name="rows[][pkg_uom_id]" class="form-control pkg-uom-select">
                    <option value="">—</option>
                    <?php foreach ($pkgUoms as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $u['id']==$puid?'selected':'' ?>><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Rate</label>
                <input type="number" name="rows[][rate]" class="form-control rate-input" min="0" step="0.01" value="<?= $rate ?>" placeholder="0.00">
            </div>
            <div class="form-group">
                <label class="form-label">Amount</label>
                <input type="number" name="rows[][amount]" class="form-control amount-input" min="0" step="0.01" value="<?= $amount ?>" placeholder="0.00" readonly>
            </div>
        </div>
    </div>
    <?php return ob_get_clean();
}

function soGroupRowHtml(array $groups, array $qtyUoms, array $pkgUoms, array $d = [], $defaultQtyUomId = null, $defaultPkgUomId = null): string {
    $gid  = $d['group_id']    ?? 0;
    $qty  = $d['qty']         ?? '';
    $qid  = $d['qty_uom_id']  ?? 0;
    $pkg  = $d['pkg']         ?? '';
    $puid = $d['pkg_uom_id']  ?? 0;
    
    /* Get group component product IDs for data attributes */
    $p1_id = 0; $p2_id = 0;
    foreach ($groups as $g) {
        if ($g['id'] == $gid) {
            $p1_id = $g['p1_id'];
            $p2_id = $g['p2_id'];
            break;
        }
    }
    
    ob_start(); ?>
    <div class="product-row" data-type="group" data-p1-id="<?= $p1_id ?>" data-p2-id="<?= $p2_id ?>">
        <div class="product-row-type" style="color:var(--success)">
            <svg style="width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:2" viewBox="0 0 24 24"><polygon points="12 2 2 7 12 12 22 7 12 2"/></svg>
            Group Product
        </div>
        <div class="row-actions">
            <button type="button" class="btn btn-xs btn-ghost btn-clone-row" title="Clone">⧉</button>
            <button type="button" class="btn btn-xs btn-danger btn-delete-row" title="Delete">✕</button>
        </div>
        <div class="product-row-grid">
            <div class="form-group">
                <label class="form-label">Group *</label>
                <select name="rows[][group_id]" class="form-control group-select" required data-p1-id="<?= $p1_id ?>" data-p2-id="<?= $p2_id ?>">
                    <option value="">— Select Group —</option>
                    <?php foreach ($groups as $g): ?>
                        <option value="<?= $g['id'] ?>" <?= $g['id']==$gid?'selected':'' ?> data-p1-id="<?= $g['p1_id'] ?>" data-p2-id="<?= $g['p2_id'] ?>">
                            <?= htmlspecialchars($g['name']).' ('.$g['p1'].' + '.$g['p2'].')' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
                <input type="hidden" name="rows[][row_type]" value="group">
            </div>
            <div class="form-group">
                <label class="form-label">Qty (Product 1)</label>
                <input type="number" name="rows[][qty_p1]" class="form-control qty-input" min="0" step="0.001" value="<?= $qty ?>" <?= $p1_id ? '' : 'disabled' ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Qty Unit (P1)</label>
                <select name="rows[][qty_uom_id_p1]" class="form-control qty-uom-select" <?= $p1_id ? '' : 'disabled' ?>>
                    <option value="">—</option>
                    <?php foreach ($qtyUoms as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $u['id']==$qid?'selected':'' ?>><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Pkg (Product 1)</label>
                <input type="number" name="rows[][pkg_p1]" class="form-control pkg-input" min="0" step="0.001" value="<?= $pkg ?>" <?= $p1_id ? '' : 'disabled' ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Pkg Unit (P1)</label>
                <select name="rows[][pkg_uom_id_p1]" class="form-control pkg-uom-select" <?= $p1_id ? '' : 'disabled' ?>>
                    <option value="">—</option>
                    <?php foreach ($pkgUoms as $u): ?>
                        <option value="<?= $u['id'] ?>" <?= $u['id']==$puid?'selected':'' ?>><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="product-row-grid" style="border-top:1px solid var(--border);padding-top:10px;margin-top:10px">
            <div class="form-group">
                <label class="form-label">Qty (Product 2)</label>
                <input type="number" name="rows[][qty_p2]" class="form-control qty-input" min="0" step="0.001" value="" <?= $p2_id ? '' : 'disabled' ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Qty Unit (P2)</label>
                <select name="rows[][qty_uom_id_p2]" class="form-control qty-uom-select" <?= $p2_id ? '' : 'disabled' ?>>
                    <option value="">—</option>
                    <?php foreach ($qtyUoms as $u): ?>
                        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Pkg (Product 2)</label>
                <input type="number" name="rows[][pkg_p2]" class="form-control pkg-input" min="0" step="0.001" value="" <?= $p2_id ? '' : 'disabled' ?>>
            </div>
            <div class="form-group">
                <label class="form-label">Pkg Unit (P2)</label>
                <select name="rows[][pkg_uom_id_p2]" class="form-control pkg-uom-select" <?= $p2_id ? '' : 'disabled' ?>>
                    <option value="">—</option>
                    <?php foreach ($pkgUoms as $u): ?>
                        <option value="<?= $u['id'] ?>"><?= htmlspecialchars($u['value']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
    <?php return ob_get_clean();
}
?>

<script>
// BASE is defined globally in app.js
/* ── Dynamic row HTML (JS templates) ──────────────────────────── */
const productOptsHtml = `<option value="">— Select Product —</option><?php
    foreach ($products as $p) echo "<option value='{$p['id']}'>" . htmlspecialchars($p['value'], ENT_QUOTES) . '</option>';
?>`;
const groupOptsHtml = `<option value="">— Select Group —</option><?php
    foreach ($groups as $g) echo "<option value='{$g['id']}'>" . htmlspecialchars($g['name'].' ('.$g['p1'].' + '.$g['p2'].')', ENT_QUOTES) . '</option>';
?>`;
const qtyUomHtml = `<option value="">—</option><?php
    foreach ($qtyUoms as $u) echo "<option value='{$u['id']}'>" . htmlspecialchars($u['value'], ENT_QUOTES) . '</option>';
?>`;
const pkgUomHtml = `<option value="">—</option><?php
    foreach ($pkgUoms as $u) echo "<option value='{$u['id']}'>" . htmlspecialchars($u['value'], ENT_QUOTES) . '</option>';
?>`;

function makeSingleRow() {
    const d = document.createElement('div');
    d.className = 'product-row'; d.dataset.type = 'single';
    d.innerHTML = `
        <div class="product-row-type"><svg style="width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:2" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/></svg> Single Product</div>
        <div class="row-actions">
            <button type="button" class="btn btn-xs btn-ghost btn-clone-row">⧉</button>
            <button type="button" class="btn btn-xs btn-danger btn-delete-row">✕</button>
        </div>
        <div class="product-row-grid">
            <div class="form-group"><label class="form-label">Product *</label>
                <select name="rows[][product_id]" class="form-control" required>${productOptsHtml}</select>
                <input type="hidden" name="rows[][row_type]" value="single">
            </div>
            <div class="form-group"><label class="form-label">Qty</label>
                <input type="number" name="rows[][qty]" class="form-control qty-input" min="0" step="0.001"></div>
            <div class="form-group"><label class="form-label">Qty Unit</label>
                <select name="rows[][qty_uom_id]" class="form-control qty-uom-select">${qtyUomHtml}</select></div>
            <div class="form-group"><label class="form-label">Pkg</label>
                <input type="number" name="rows[][pkg]" class="form-control pkg-input" min="0" step="0.001"></div>
            <div class="form-group"><label class="form-label">Pkg Unit</label>
                <select name="rows[][pkg_uom_id]" class="form-control pkg-uom-select">${pkgUomHtml}</select></div>
            <div class="form-group"><label class="form-label">Rate</label>
                <input type="number" name="rows[][rate]" class="form-control rate-input" min="0" step="0.01" placeholder="0.00"></div>
            <div class="form-group"><label class="form-label">Amount</label>
                <input type="number" name="rows[][amount]" class="form-control amount-input" min="0" step="0.01" placeholder="0.00" readonly></div>
        </div>`;
    
    // Add event listeners for auto-calculation
    const qtyInput = d.querySelector('.qty-input');
    const rateInput = d.querySelector('.rate-input');
    const amountInput = d.querySelector('.amount-input');
    
    function updateAmount() {
        const qty = parseFloat(qtyInput.value) || 0;
        const rate = parseFloat(rateInput.value) || 0;
        amountInput.value = (qty * rate).toFixed(2);
    }
    
    qtyInput.addEventListener('input', updateAmount);
    rateInput.addEventListener('input', updateAmount);
    
    return d;
}

function makeGroupRow() {
    const d = document.createElement('div');
    d.className = 'product-row'; d.dataset.type = 'group';
    d.dataset.p1Id = ''; d.dataset.p2Id = '';
    d.innerHTML = `
        <div class="product-row-type" style="color:var(--success)"><svg style="width:12px;height:12px;stroke:currentColor;fill:none;stroke-width:2" viewBox="0 0 24 24"><polygon points="12 2 2 7 12 12 22 7 12 2"/></svg> Group Product</div>
        <div class="row-actions">
            <button type="button" class="btn btn-xs btn-ghost btn-clone-row">⧉</button>
            <button type="button" class="btn btn-xs btn-danger btn-delete-row">✕</button>
        </div>
        <div class="product-row-grid">
            <div class="form-group"><label class="form-label">Group *</label>
                <select name="rows[][group_id]" class="form-control group-select" required data-p1-id="" data-p2-id="">${groupOptsHtml}</select>
                <input type="hidden" name="rows[][row_type]" value="group">
            </div>
            <div class="form-group"><label class="form-label">Qty (Product 1)</label>
                <input type="number" name="rows[][qty_p1]" class="form-control qty-input" min="0" step="0.001" disabled></div>
            <div class="form-group"><label class="form-label">Qty Unit (P1)</label>
                <select name="rows[][qty_uom_id_p1]" class="form-control qty-uom-select" disabled>${qtyUomHtml}</select></div>
            <div class="form-group"><label class="form-label">Pkg (Product 1)</label>
                <input type="number" name="rows[][pkg_p1]" class="form-control pkg-input" min="0" step="0.001" disabled></div>
            <div class="form-group"><label class="form-label">Pkg Unit (P1)</label>
                <select name="rows[][pkg_uom_id_p1]" class="form-control pkg-uom-select" disabled>${pkgUomHtml}</select></div>
        </div>
        <div class="product-row-grid" style="border-top:1px solid var(--border);padding-top:10px;margin-top:10px">
            <div class="form-group"><label class="form-label">Qty (Product 2)</label>
                <input type="number" name="rows[][qty_p2]" class="form-control qty-input" min="0" step="0.001" disabled></div>
            <div class="form-group"><label class="form-label">Qty Unit (P2)</label>
                <select name="rows[][qty_uom_id_p2]" class="form-control qty-uom-select" disabled>${qtyUomHtml}</select></div>
            <div class="form-group"><label class="form-label">Pkg (Product 2)</label>
                <input type="number" name="rows[][pkg_p2]" class="form-control pkg-input" min="0" step="0.001" disabled></div>
            <div class="form-group"><label class="form-label">Pkg Unit (P2)</label>
                <select name="rows[][pkg_uom_id_p2]" class="form-control pkg-uom-select" disabled>${pkgUomHtml}</select></div>
        </div>`;
    
    // Add change handler for group select
    const groupSelect = d.querySelector('.group-select');
    groupSelect.addEventListener('change', function() {
        const opt = this.options[this.selectedIndex];
        const p1Id = opt.dataset.p1Id || '';
        const p2Id = opt.dataset.p2Id || '';
        d.dataset.p1Id = p1Id;
        d.dataset.p2Id = p2Id;
        this.dataset.p1Id = p1Id;
        this.dataset.p2Id = p2Id;
        
        // Enable/disable fields based on product IDs
        const p1Fields = d.querySelectorAll('[name*="_p1"]');
        const p2Fields = d.querySelectorAll('[name*="_p2"]');
        p1Fields.forEach(f => f.disabled = !p1Id);
        p2Fields.forEach(f => f.disabled = !p2Id);
    });
    
    return d;
}

document.getElementById('addSingleRow').addEventListener('click', () => {
    document.getElementById('productRows').appendChild(makeSingleRow());
    updateTotals();
});
document.getElementById('addGroupRow').addEventListener('click', () => {
    document.getElementById('productRows').appendChild(makeGroupRow());
    updateTotals();
});

document.getElementById('clearBtn').addEventListener('click', () => {
    document.getElementById('stockOutForm').reset();
    const rows = document.getElementById('productRows');
    rows.innerHTML = '';
    rows.appendChild(makeSingleRow());
    updateTotals();
});

/* ── Auto Invoice ─────────────────────────────────────────────── */
document.getElementById('autoInvoice').addEventListener('change', function () {
    const field = document.getElementById('invoiceField');
    if (this.checked) {
        fetch(`${BASE}/modules/stock_out/ajax_stock_out.php?action=auto_invoice`)
            .then(r => r.json())
            .then(d => { field.value = d.invoice; field.readOnly = true; });
    } else {
        field.value = '';
        field.readOnly = false;
    }
});

/* ── Form Submit ──────────────────────────────────────────────── */
document.getElementById('stockOutForm').addEventListener('submit', async e => {
    e.preventDefault();
    const form = e.target;
    const rows = [];
    form.querySelectorAll('.product-row').forEach(row => {
        const type = row.dataset.type;
        if (type === 'single') {
            const qty = parseFloat(row.querySelector('.qty-input')?.value) || 0;
            const rate = parseFloat(row.querySelector('.rate-input')?.value) || 0;
            rows.push({
                row_type:   'single',
                product_id: row.querySelector('[name*="product_id"]')?.value || null,
                group_id:   null,
                qty:        qty,
                qty_uom_id: row.querySelector('.qty-uom-select')?.value || null,
                pkg:        row.querySelector('.pkg-input')?.value     || 0,
                pkg_uom_id: row.querySelector('.pkg-uom-select')?.value || null,
                rate:       rate,
                amount:     qty * rate,
            });
        } else if (type === 'group') {
            // For group products, we create TWO separate item rows - one for each component product
            const groupId = row.querySelector('[name*="group_id"]')?.value || null;
            const p1Id = row.dataset.p1Id || '';
            const p2Id = row.dataset.p2Id || '';
            
            // Product 1 row
            if (p1Id) {
                const qty1 = parseFloat(row.querySelector('[name*="qty_p1"]')?.value) || 0;
                const rate1 = parseFloat(row.querySelector('[name*="rate_p1"]')?.value) || 0;
                rows.push({
                    row_type:   'group_p1',
                    product_id: parseInt(p1Id),
                    group_id:   groupId ? parseInt(groupId) : null,
                    qty:        qty1,
                    qty_uom_id: row.querySelector('[name*="qty_uom_id_p1"]')?.value || null,
                    pkg:        row.querySelector('[name*="pkg_p1"]')?.value     || 0,
                    pkg_uom_id: row.querySelector('[name*="pkg_uom_id_p1"]')?.value || null,
                    rate:       rate1,
                    amount:     qty1 * rate1,
                });
            }
            // Product 2 row
            if (p2Id) {
                const qty2 = parseFloat(row.querySelector('[name*="qty_p2"]')?.value) || 0;
                const rate2 = parseFloat(row.querySelector('[name*="rate_p2"]')?.value) || 0;
                rows.push({
                    row_type:   'group_p2',
                    product_id: parseInt(p2Id),
                    group_id:   groupId ? parseInt(groupId) : null,
                    qty:        qty2,
                    qty_uom_id: row.querySelector('[name*="qty_uom_id_p2"]')?.value || null,
                    pkg:        row.querySelector('[name*="pkg_p2"]')?.value     || 0,
                    pkg_uom_id: row.querySelector('[name*="pkg_uom_id_p2"]')?.value || null,
                    rate:       rate2,
                    amount:     qty2 * rate2,
                });
            }
        }
    });

    const payload = {
        id:           form.querySelector('[name="id"]').value,
        date:         form.querySelector('[name="date"]').value,
        invoice:      form.querySelector('[name="invoice"]').value,
        invoice_auto: document.getElementById('autoInvoice').checked ? 1 : 0,
        company_id:   form.querySelector('[name="company_id"]').value,
        note:         form.querySelector('[name="note"]').value,
        rows:         JSON.stringify(rows)
    };

    const btn = document.getElementById('saveBtn');
    btn.disabled = true; btn.textContent = 'Saving…';
    const r = await apiPost(`${BASE}/modules/stock_out/ajax_stock_out.php`, { action: 'save', ...payload });
    btn.disabled = false; btn.textContent = payload.id ? 'Update' : 'Save';

    if (r.success) {
        showToast('Stock Out saved!', 'success');
        setTimeout(() => window.location.href = 'index.php', 800);
    } else {
        showToast(r.error || 'Error saving.', 'error');
    }
});

document.addEventListener("DOMContentLoaded", () => setTimeout(updateTotals, 150));
</script>

<?php
require_once '../../includes/footer.php';
include_layout_footer();
?>
