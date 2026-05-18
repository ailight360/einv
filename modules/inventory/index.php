<?php
require_once '../../includes/config.php';
require_once '../../includes/header.php';
include_layout_header('Inventory', 'inventory');

/* ── Net qty per product per uom = Stock In - Stock Out ── */
$allProducts = db()->query(
    "SELECT * FROM dropdown_values WHERE type='product' ORDER BY value"
)->fetchAll();

/* Stock In: single items + group components */
$siQtySingle = db()->query("
    SELECT i.product_id,
           COALESCE(qu.value,'') AS uom,
           COALESCE(pu.value,'') AS pkg_uom,
           SUM(i.qty)  AS total_qty,
           SUM(i.pkg)  AS total_pkg
    FROM stock_in_items i
    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
    LEFT JOIN dropdown_values pu ON i.pkg_uom_id = pu.id
    WHERE i.row_type = 'single' AND i.product_id IS NOT NULL
    GROUP BY i.product_id, i.qty_uom_id, i.pkg_uom_id
")->fetchAll();

/* Stock In: group products - expand to component products */
$siQtyGroup = db()->query("
    SELECT gp.product1_id AS product_id,
           COALESCE(qu.value,'') AS uom,
           COALESCE(pu.value,'') AS pkg_uom,
           SUM(i.qty)  AS total_qty,
           SUM(i.pkg)  AS total_pkg
    FROM stock_in_items i
    JOIN group_products gp ON i.group_id = gp.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
    LEFT JOIN dropdown_values pu ON i.pkg_uom_id = pu.id
    WHERE i.row_type = 'group' AND i.group_id IS NOT NULL
    GROUP BY gp.product1_id, i.qty_uom_id, i.pkg_uom_id
    UNION ALL
    SELECT gp.product2_id AS product_id,
           COALESCE(qu.value,'') AS uom,
           COALESCE(pu.value,'') AS pkg_uom,
           SUM(i.qty)  AS total_qty,
           SUM(i.pkg)  AS total_pkg
    FROM stock_in_items i
    JOIN group_products gp ON i.group_id = gp.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
    LEFT JOIN dropdown_values pu ON i.pkg_uom_id = pu.id
    WHERE i.row_type = 'group' AND i.group_id IS NOT NULL
    GROUP BY gp.product2_id, i.qty_uom_id, i.pkg_uom_id
")->fetchAll();

/* Stock Out: single items + group components */
$soQtySingle = db()->query("
    SELECT i.product_id,
           COALESCE(qu.value,'') AS uom,
           COALESCE(pu.value,'') AS pkg_uom,
           SUM(i.qty)  AS total_qty,
           SUM(i.pkg)  AS total_pkg
    FROM stock_out_items i
    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
    LEFT JOIN dropdown_values pu ON i.pkg_uom_id = pu.id
    WHERE i.row_type = 'single' AND i.product_id IS NOT NULL
    GROUP BY i.product_id, i.qty_uom_id, i.pkg_uom_id
")->fetchAll();

/* Stock Out: group products - expand to component products */
$soQtyGroup = db()->query("
    SELECT gp.product1_id AS product_id,
           COALESCE(qu.value,'') AS uom,
           COALESCE(pu.value,'') AS pkg_uom,
           SUM(i.qty)  AS total_qty,
           SUM(i.pkg)  AS total_pkg
    FROM stock_out_items i
    JOIN group_products gp ON i.group_id = gp.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
    LEFT JOIN dropdown_values pu ON i.pkg_uom_id = pu.id
    WHERE i.row_type = 'group' AND i.group_id IS NOT NULL
    GROUP BY gp.product1_id, i.qty_uom_id, i.pkg_uom_id
    UNION ALL
    SELECT gp.product2_id AS product_id,
           COALESCE(qu.value,'') AS uom,
           COALESCE(pu.value,'') AS pkg_uom,
           SUM(i.qty)  AS total_qty,
           SUM(i.pkg)  AS total_pkg
    FROM stock_out_items i
    JOIN group_products gp ON i.group_id = gp.id
    LEFT JOIN dropdown_values qu ON i.qty_uom_id = qu.id
    LEFT JOIN dropdown_values pu ON i.pkg_uom_id = pu.id
    WHERE i.row_type = 'group' AND i.group_id IS NOT NULL
    GROUP BY gp.product2_id, i.qty_uom_id, i.pkg_uom_id
")->fetchAll();

/* Combine single and group quantities */
$siQty = array_merge($siQtySingle, $siQtyGroup);
$soQty = array_merge($soQtySingle, $soQtyGroup);

/* Build net maps [pid][uom] */
$netQty = []; $netPkg = [];
foreach ($siQty as $r) {
    $pid = $r['product_id']; $uom = $r['uom']; $pum = $r['pkg_uom'];
    $netQty[$pid][$uom] = ($netQty[$pid][$uom] ?? 0) + (float)$r['total_qty'];
    $netPkg[$pid][$pum] = ($netPkg[$pid][$pum] ?? 0) + (float)$r['total_pkg'];
}
foreach ($soQty as $r) {
    $pid = $r['product_id']; $uom = $r['uom']; $pum = $r['pkg_uom'];
    $netQty[$pid][$uom] = ($netQty[$pid][$uom] ?? 0) - (float)$r['total_qty'];
    $netPkg[$pid][$pum] = ($netPkg[$pid][$pum] ?? 0) - (float)$r['total_pkg'];
}

/* Group availability */
$groups = db()->query("
    SELECT g.*, p1.value AS p1_name, p1.id AS p1_id, p2.value AS p2_name, p2.id AS p2_id
    FROM group_products g
    JOIN dropdown_values p1 ON g.product1_id = p1.id
    JOIN dropdown_values p2 ON g.product2_id = p2.id
    ORDER BY g.name
")->fetchAll();

$groupAvailability = [];
foreach ($groups as $g) {
    $p1Qty = array_sum($netQty[$g['p1_id']] ?? []);
    $p2Qty = array_sum($netQty[$g['p2_id']] ?? []);
    $groupAvailability[$g['id']] = [
        'group'  => $g,
        'p1_qty' => max(0, $p1Qty),
        'p2_qty' => max(0, $p2Qty),
        'avail'  => max(0, (int)min($p1Qty, $p2Qty)),
    ];
}

function fmtQty($n): string {
    $v = (float)$n;
    if ($v == 0) return '0';
    return $v == (int)$v ? (string)(int)$v : number_format($v, 3);
}

/* ── Build flat rows (NO rowspan — needed for JS hide/filter) ── */
/* Each product gets ONE summary row showing all UoMs concatenated */
$invRows = [];
foreach ($allProducts as $prod) {
    $pid        = $prod['id'];
    $qtyMap     = $netQty[$pid] ?? [];
    $pkgMap     = $netPkg[$pid] ?? [];
    $totalQty   = array_sum($qtyMap);

    /* Build display strings for Qty and Pkg */
    $qtyParts = [];
    foreach ($qtyMap as $uom => $val) {
        if ($val != 0) $qtyParts[] = ['val' => $val, 'uom' => $uom];
    }
    $pkgParts = [];
    foreach ($pkgMap as $uom => $val) {
        if ($val != 0) $pkgParts[] = ['val' => $val, 'uom' => $uom];
    }

    $invRows[] = [
        'id'       => $pid,
        'name'     => $prod['value'],
        'totalQty' => $totalQty,
        'isZero'   => $totalQty <= 0,
        'qtyParts' => $qtyParts,
        'pkgParts' => $pkgParts,
    ];
}
?>

<!-- ── Toolbar ─────────────────────────────────────────────── -->
<div class="card">
    <div class="card-header">
        <span class="card-title">Inventory Manager</span>
        <div style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
            <div class="search-bar">
                <svg viewBox="0 0 24 24"><circle cx="11" cy="11" r="8"/><line x1="21" y1="21" x2="16.65" y2="16.65"/></svg>
                <input type="text" id="invSearch" placeholder="Search product…">
            </div>
            <label class="check-row">
                <input type="checkbox" id="hideZero" checked> Hide Zero Stock
            </label>
            <button class="btn btn-ghost btn-sm" onclick="window.print()">
                <svg viewBox="0 0 24 24" style="width:14px;height:14px;stroke:currentColor;fill:none;stroke-width:2">
                    <polyline points="6 9 6 2 18 2 18 9"/>
                    <path d="M6 18H4a2 2 0 01-2-2v-5a2 2 0 012-2h16a2 2 0 012 2v5a2 2 0 01-2 2h-2"/>
                    <rect x="6" y="14" width="12" height="8"/>
                </svg>
                Print Inventory
            </button>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table" id="invTable">
            <thead><tr>
                <th>Product Name</th>
                <th>Quantity</th>
                <th>Packages</th>
                <th>Status</th>
            </tr></thead>
            <tbody id="invTbody"></tbody>
        </table>
    </div>

    <div class="pagination" id="invPagination"></div>

    <div id="noResultsMsg" style="display:none;padding:20px;text-align:center;color:var(--text-3);font-size:13px">
        No products match your filter.
    </div>
</div>

<!-- ── Group Product Availability ─────────────────────────── -->
<?php if (!empty($groups)): ?>
<div class="card" style="margin-top:20px">
    <div class="card-header"><span class="card-title">Group Product Availability</span></div>
    <div class="table-wrap">
        <table class="data-table">
            <thead><tr>
                <th>Group Name</th>
                <th>Product 1</th>
                <th style="text-align:right">P1 Stock</th>
                <th>Product 2</th>
                <th style="text-align:right">P2 Stock</th>
                <th style="text-align:right">Sets Available</th>
                <th>Status</th>
            </tr></thead>
            <tbody>
                <?php foreach ($groupAvailability as $ga):
                    $avail = $ga['avail'];
                    $g     = $ga['group'];
                ?>
                <tr>
                    <td><strong><?= htmlspecialchars($g['name']) ?></strong></td>
                    <td><?= htmlspecialchars($g['p1_name']) ?></td>
                    <td style="text-align:right;font-family:var(--font-mono);font-weight:600">
                        <?= fmtQty($ga['p1_qty']) ?>
                    </td>
                    <td><?= htmlspecialchars($g['p2_name']) ?></td>
                    <td style="text-align:right;font-family:var(--font-mono);font-weight:600">
                        <?= fmtQty($ga['p2_qty']) ?>
                    </td>
                    <td style="text-align:right;font-family:var(--font-mono);font-size:16px;font-weight:700;
                        color:<?= $avail > 0 ? 'var(--success)' : 'var(--danger)' ?>">
                        <?= $avail ?>
                    </td>
                    <td>
                        <?php if ($avail <= 0): ?>
                            <span class="badge badge-red">Not Available</span>
                        <?php elseif ($avail < 5): ?>
                            <span class="badge badge-orange">Low (<?= $avail ?>)</span>
                        <?php else: ?>
                            <span class="badge badge-green">Available</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
require_once '../../includes/footer.php';
include_layout_footer();
?>

<script>
let invPage = 1;
const invPerPage = 15;
let filteredInvRows = [];

// Convert PHP array to JS for client-side filtering/pagination
const allInvRows = <?= json_encode($invRows) ?>;

function fmtQtyJS(n) {
    const v = parseFloat(n);
    if (v === 0) return '0';
    return v === Math.floor(v) ? v.toString() : v.toFixed(3).replace(/\.?0+$/, '');
}

function renderInventory(page = 1) {
    invPage = page;
    const hideZ  = document.getElementById('hideZero').checked;
    const search = document.getElementById('invSearch').value.toLowerCase().trim();
    
    // Filter rows
    filteredInvRows = allInvRows.filter(row => {
        const isZero = row.totalQty <= 0;
        const nameMatch = row.name.toLowerCase().includes(search);
        const zeroMatch = !hideZ || !isZero;
        return nameMatch && zeroMatch;
    });
    
    const tbody = document.getElementById('invTbody');
    
    if (filteredInvRows.length === 0) {
        tbody.innerHTML = `<tr><td colspan="4"><div class="empty-state">
            <svg viewBox="0 0 24 24"><rect x="2" y="3" width="20" height="14" rx="2"/><line x1="8" y1="21" x2="16" y2="21"/><line x1="12" y1="17" x2="12" y2="21"/></svg>
            <p>No products match your filter.</p></div></td></tr>`;
        document.getElementById('invPagination').innerHTML = '';
        document.getElementById('noResultsMsg').style.display = 'none';
        return;
    }
    
    // Paginate
    const totalPages = Math.ceil(filteredInvRows.length / invPerPage);
    const start = (page - 1) * invPerPage;
    const pageRows = filteredInvRows.slice(start, start + invPerPage);
    
    tbody.innerHTML = pageRows.map(row => {
        const qtyHtml = row.qtyParts.length === 0 
            ? '<span style="color:var(--text-3)">0</span>'
            : row.qtyParts.map(p => 
                `<span class="badge ${p.val < 0 ? 'badge-red' : 'badge-blue'}" style="margin:1px">${fmtQtyJS(p.val)} ${p.uom}</span>`
              ).join('');
        
        const pkgHtml = row.pkgParts.length === 0
            ? '<span style="color:var(--text-3)">0</span>'
            : row.pkgParts.map(p =>
                `<span class="badge ${p.val < 0 ? 'badge-red' : 'badge-orange'}" style="margin:1px">${fmtQtyJS(p.val)} ${p.uom}</span>`
              ).join('');
        
        let statusBadge;
        if (row.totalQty < 0) statusBadge = '<span class="badge badge-red">⚠ Negative</span>';
        else if (row.totalQty == 0) statusBadge = '<span class="badge badge-gray">Out of Stock</span>';
        else if (row.totalQty < 10) statusBadge = '<span class="badge badge-orange">Low Stock</span>';
        else statusBadge = '<span class="badge badge-green">In Stock</span>';
        
        return `<tr class="inv-row ${row.isZero ? 'zero-row' : ''}" data-product="${row.name.toLowerCase()}" data-zero="${row.isZero ? '1' : '0'}">
            <td><strong>${row.name}</strong></td>
            <td>${qtyHtml}</td>
            <td>${pkgHtml}</td>
            <td>${statusBadge}</td>
        </tr>`;
    }).join('');
    
    buildPagination('invPagination', filteredInvRows.length, invPerPage, invPage, renderInventory);
}

document.getElementById('hideZero').addEventListener('change', () => renderInventory(1));
document.getElementById('invSearch').addEventListener('input', debounce(() => renderInventory(1)));
renderInventory(1);
</script>

<style>
@media print {
    .sidebar,.topbar,.btn,.search-bar,label[for="hideZero"],.check-row { display:none!important }
    .main-wrap { margin:0!important }
    .page-content { padding:0!important }
    .card { box-shadow:none!important;border:none!important }
    .zero-row { display:none!important }
}
</style>
