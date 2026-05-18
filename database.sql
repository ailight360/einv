-- ============================================================
--  Inventory ERP - Complete Database Schema
--  Compatible: MySQL 5.7+ / MariaDB 10.3+
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+00:00";

-- -----------------------------------------------
-- Dropdown Values (Products, MFG, Qty UoM, etc.)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `dropdown_values` (
  `id`         INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `type`       ENUM('product','mfg','qty_uom','pkg_uom','sources') NOT NULL,
  `value`      VARCHAR(150) NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_type_value` (`type`,`value`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Group Products
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `group_products` (
  `id`         INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(150) NOT NULL,
  `product1_id` INT(11) UNSIGNED NOT NULL,
  `product2_id` INT(11) UNSIGNED NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_gp_p1` (`product1_id`),
  KEY `fk_gp_p2` (`product2_id`),
  FOREIGN KEY (`product1_id`) REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`product2_id`) REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Company Contacts (Stock Out customers)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `companies` (
  `id`         INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`       VARCHAR(200) NOT NULL,
  `address`    TEXT,
  `mobile`     VARCHAR(30),
  `remarks`    TEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Company Profile (Own Company for Print header)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `company_profile` (
  `id`           INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_name` VARCHAR(200),
  `address`      TEXT,
  `mobile`       VARCHAR(30),
  `email`        VARCHAR(150),
  `logo`         VARCHAR(255),
  `updated_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `company_profile` (`id`,`company_name`) VALUES (1,'My Company');

-- -----------------------------------------------
-- App Settings (theme, accent, layout)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `app_settings` (
  `key_name`  VARCHAR(80) NOT NULL,
  `key_value` VARCHAR(255),
  PRIMARY KEY (`key_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO `app_settings` VALUES
  ('theme','light'),
  ('accent_color','#2563eb'),
  ('layout','auto'),
  ('default_qty_uom','Pcs'),
  ('default_pkg_uom','Packets');

-- -----------------------------------------------
-- Stock In Header
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_in` (
  `id`         INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `date`       DATE NOT NULL,
  `shift`      ENUM('day','night') NOT NULL DEFAULT 'day',
  `mfg_id`     INT(11) UNSIGNED NOT NULL,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_si_mfg` (`mfg_id`),
  FOREIGN KEY (`mfg_id`) REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Stock In Lines (both single & group)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_in_items` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `stock_in_id`   INT(11) UNSIGNED NOT NULL,
  `row_type`      ENUM('single','group') NOT NULL DEFAULT 'single',
  `product_id`    INT(11) UNSIGNED,        -- dropdown product (single)
  `group_id`      INT(11) UNSIGNED,        -- group_products.id (group)
  `qty`           DECIMAL(12,3) DEFAULT 0,
  `qty_uom_id`    INT(11) UNSIGNED,
  `pkg`           DECIMAL(12,3) DEFAULT 0,
  `pkg_uom_id`    INT(11) UNSIGNED,
  `sort_order`    TINYINT UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_sii_si`  (`stock_in_id`),
  FOREIGN KEY (`stock_in_id`) REFERENCES `stock_in`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`)  REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`group_id`)    REFERENCES `group_products`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`qty_uom_id`)  REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`pkg_uom_id`)  REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Stock Out Header
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_out` (
  `id`           INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `date`         DATE NOT NULL,
  `invoice`      VARCHAR(80),
  `invoice_auto` TINYINT(1) DEFAULT 0,
  `company_id`   INT(11) UNSIGNED NOT NULL,
  `note`         TEXT,
  `created_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_so_co` (`company_id`),
  FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Stock Out Lines
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `stock_out_items` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `stock_out_id`  INT(11) UNSIGNED NOT NULL,
  `row_type`      ENUM('single','group') NOT NULL DEFAULT 'single',
  `product_id`    INT(11) UNSIGNED,
  `group_id`      INT(11) UNSIGNED,
  `qty`           DECIMAL(12,3) DEFAULT 0,
  `qty_uom_id`    INT(11) UNSIGNED,
  `pkg`           DECIMAL(12,3) DEFAULT 0,
  `pkg_uom_id`    INT(11) UNSIGNED,
  `rate`          DECIMAL(12,2) DEFAULT 0,
  `amount`        DECIMAL(12,2) DEFAULT 0,
  `sort_order`    TINYINT UNSIGNED DEFAULT 0,
  PRIMARY KEY (`id`),
  KEY `fk_soi_so` (`stock_out_id`),
  FOREIGN KEY (`stock_out_id`) REFERENCES `stock_out`(`id`) ON DELETE CASCADE,
  FOREIGN KEY (`product_id`)   REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`group_id`)     REFERENCES `group_products`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`qty_uom_id`)   REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT,
  FOREIGN KEY (`pkg_uom_id`)   REFERENCES `dropdown_values`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Resin Records
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `resin_records` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `date`          DATE NOT NULL,
  `shift`         ENUM('day','night') NOT NULL DEFAULT 'day',
  `transaction`   ENUM('in','out') NOT NULL DEFAULT 'in',
  `source_id`     INT(11) UNSIGNED,
  `pp`            DECIMAL(10,3) DEFAULT 0,
  `lldpe`         DECIMAL(10,3) DEFAULT 0,
  `hdpe`          DECIMAL(10,3) DEFAULT 0,
  `fg_pp`         DECIMAL(10,3) DEFAULT 0,
  `tpt`           DECIMAL(10,3) DEFAULT 0,
  `cc`            DECIMAL(10,3) DEFAULT 0,
  `bags`          DECIMAL(10,3) DEFAULT 0,
  `kgs`           DECIMAL(10,3) DEFAULT 0,
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_rr_src` (`source_id`),
  FOREIGN KEY (`source_id`) REFERENCES `dropdown_values`(`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Performance indexes
-- -----------------------------------------------
CREATE INDEX IF NOT EXISTS idx_si_date    ON stock_in(date);
CREATE INDEX IF NOT EXISTS idx_si_mfg    ON stock_in(mfg_id);
CREATE INDEX IF NOT EXISTS idx_so_date   ON stock_out(date);
CREATE INDEX IF NOT EXISTS idx_so_co     ON stock_out(company_id);
CREATE INDEX IF NOT EXISTS idx_rr_date   ON resin_records(date);
CREATE INDEX IF NOT EXISTS idx_rr_txn    ON resin_records(transaction);
CREATE INDEX IF NOT EXISTS idx_sii_sid   ON stock_in_items(stock_in_id);
CREATE INDEX IF NOT EXISTS idx_soi_soid  ON stock_out_items(stock_out_id);

-- -----------------------------------------------
-- Users (login system)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `username`      VARCHAR(80) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name`     VARCHAR(150) NOT NULL DEFAULT '',
  `role`          ENUM('admin','user') NOT NULL DEFAULT 'user',
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default admin: username=admin  password=admin123  (CHANGE THIS after first login)
INSERT IGNORE INTO `users` (`username`,`password_hash`,`full_name`,`role`)
VALUES ('admin', '$2y$12$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Administrator', 'admin');

-- -----------------------------------------------
-- Print Layouts (customizable HTML templates)
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `print_layouts` (
  `id`           INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `name`         VARCHAR(150) NOT NULL,
  `type`         ENUM('stock_in','stock_out') NOT NULL,
  `html_content` TEXT NOT NULL,
  `is_default`   TINYINT(1) DEFAULT 0,
  `created_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `updated_at`   TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_name_type` (`name`,`type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- -----------------------------------------------
-- Customer Payments & Due Tracking
-- -----------------------------------------------
CREATE TABLE IF NOT EXISTS `customer_ledger` (
  `id`            INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
  `company_id`    INT(11) UNSIGNED NOT NULL,
  `date`          DATE NOT NULL,
  `type`          ENUM('invoice','payment','credit_note') NOT NULL,
  `reference_id`  INT(11) UNSIGNED,  -- stock_out.id for invoice, payment record id for payment
  `reference_no`  VARCHAR(80),       -- Invoice number or Payment receipt number
  `debit`         DECIMAL(12,2) DEFAULT 0,  -- Amount owed by customer (invoices)
  `credit`        DECIMAL(12,2) DEFAULT 0,  -- Amount paid by customer (payments)
  `balance`       DECIMAL(12,2) DEFAULT 0,  -- Running balance
  `remarks`       TEXT,
  `payment_method` ENUM('cash','bank_transfer','cheque','online','other'),
  `cheque_no`     VARCHAR(50),
  `bank_name`     VARCHAR(100),
  `created_at`    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `fk_cl_company` (`company_id`),
  FOREIGN KEY (`company_id`) REFERENCES `companies`(`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Default Stock Out Layout
INSERT IGNORE INTO `print_layouts` (`id`, `name`, `type`, `html_content`, `is_default`) VALUES
(1, 'Standard Invoice', 'stock_out', '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Invoice <?= htmlspecialchars($header["invoice"] ?: "#".$id) ?></title>
<style>
  *, *::before, *::after { box-sizing:border-box; margin:0; padding:0; }
  body { font-family:"Segoe UI", Arial, sans-serif; font-size:13px; color:#111; background:#fff; }
  .page { max-width:780px; margin:0 auto; padding:30px 28px; }
  .inv-header { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:24px; padding-bottom:16px; border-bottom:2px solid #111; }
  .company-col h2 { font-size:20px; font-weight:700; letter-spacing:-.3px; }
  .company-col p  { font-size:11px; color:#555; margin-top:3px; line-height:1.6; }
  .inv-col        { text-align:right; }
  .inv-col .inv-label { font-size:11px; text-transform:uppercase; letter-spacing:.08em; color:#888; }
  .inv-col .inv-num   { font-size:22px; font-weight:800; color:#1d4ed8; margin:2px 0 6px; }
  .inv-col p          { font-size:11px; color:#555; line-height:1.6; }
  .addresses { display:grid; grid-template-columns:1fr 1fr; gap:20px; margin-bottom:20px; }
  .addr-box  { background:#f5f6f8; border-radius:6px; padding:12px 14px; }
  .addr-box h4 { font-size:10px; text-transform:uppercase; letter-spacing:.08em; color:#888; margin-bottom:6px; }
  .addr-box p  { font-size:12px; line-height:1.6; }
  .meta-strip { display:flex; gap:16px; margin-bottom:20px; flex-wrap:wrap; }
  .meta-chip  { display:flex; flex-direction:column; background:#f0f1f3; border-radius:6px; padding:8px 14px; }
  .meta-chip span:first-child { font-size:10px; text-transform:uppercase; letter-spacing:.06em; color:#888; }
  .meta-chip span:last-child  { font-size:13px; font-weight:600; margin-top:2px; }
  table { width:100%; border-collapse:collapse; margin-bottom:16px; }
  thead tr { background:#111; color:#fff; }
  th { padding:9px 12px; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; text-align:left; }
  td { padding:9px 12px; border-bottom:1px solid #eee; font-size:12px; vertical-align:middle; }
  tbody tr:last-child td { border-bottom:none; }
  tbody tr:nth-child(even) td { background:#fafafa; }
  .badge { display:inline-block; padding:2px 8px; border-radius:999px; font-size:10px; font-weight:600; }
  .badge-blue  { background:#dbeafe; color:#1d4ed8; }
  .badge-green { background:#dcfce7; color:#15803d; }
  td.num { text-align:right; font-weight:600; font-family:monospace; }
  .totals-grid { display:grid; grid-template-columns:1fr auto; gap:0; border:1px solid #ddd; border-radius:8px; overflow:hidden; margin-bottom:16px; }
  .totals-left  { padding:14px 16px; background:#f5f6f8; }
  .totals-left h4 { font-size:10px; text-transform:uppercase; letter-spacing:.06em; color:#888; margin-bottom:8px; }
  .total-row { display:flex; gap:12px; flex-wrap:wrap; }
  .total-chip { background:#fff; border:1px solid #ddd; border-radius:6px; padding:6px 12px; text-align:center; }
  .total-chip .tc-label { font-size:10px; color:#888; text-transform:uppercase; letter-spacing:.04em; }
  .total-chip .tc-value { font-size:16px; font-weight:700; margin-top:1px; }
  .note-box { border:1px solid #ddd; border-left:3px solid #2563eb; border-radius:6px; padding:10px 14px; margin-bottom:16px; }
  .note-box h4 { font-size:10px; text-transform:uppercase; letter-spacing:.06em; color:#888; margin-bottom:4px; }
  .note-box p  { font-size:12px; color:#444; line-height:1.6; }
  .sig-row { display:grid; grid-template-columns:1fr 1fr 1fr; gap:24px; margin-top:40px; }
  .sig-box  { text-align:center; }
  .sig-box .sig-line  { border-top:1px solid #aaa; margin-bottom:4px; }
  .sig-box span { font-size:10px; color:#888; }
  .print-note { font-size:10px; color:#aaa; text-align:center; margin-top:20px; padding-top:10px; border-top:1px solid #eee; }
  @media print { body { background:#fff; } .no-print { display:none !important; } }
</style>
</head>
<body>
<div class="page">
    <div class="no-print" style="margin-bottom:16px;display:flex;gap:8px">
        <button onclick="window.print()" style="background:#2563eb;color:#fff;border:none;padding:8px 16px;border-radius:6px;font-size:13px;cursor:pointer">🖨 Print / Save PDF</button>
        <button onclick="window.close()" style="background:#f0f1f3;color:#111;border:1px solid #ddd;padding:8px 16px;border-radius:6px;font-size:13px;cursor:pointer">✕ Close</button>
    </div>
    <div class="inv-header">
        <div class="company-col">
            <?php if (!empty($profile["logo"])): ?>
                <img src="<?= UPLOAD_URL . $profile["logo"] ?>" style="height:52px;object-fit:contain;margin-bottom:8px" alt="Logo">
            <?php endif; ?>
            <h2><?= sanitize($profile["company_name"] ?? "Company Name") ?></h2>
            <?php if ($profile["address"]): ?><p><?= nl2br(sanitize($profile["address"])) ?></p><?php endif; ?>
            <?php if ($profile["mobile"]): ?><p>📞 <?= sanitize($profile["mobile"]) ?></p><?php endif; ?>
            <?php if ($profile["email"]): ?><p>✉️ <?= sanitize($profile["email"]) ?></p><?php endif; ?>
        </div>
        <div class="inv-col">
            <div class="inv-label">Delivery / Tax Invoice</div>
            <div class="inv-num"><?= htmlspecialchars($header["invoice"] ?: "INV-".str_pad($id,6,"0",STR_PAD_LEFT)) ?></div>
            <p><strong>Date:</strong> <?= $header["date"] ?></p>
            <p><strong>Doc #:</strong> <?= str_pad($id,6,"0",STR_PAD_LEFT) ?></p>
            <p><strong>Printed:</strong> <?= date("Y-m-d H:i") ?></p>
        </div>
    </div>
    <div class="addresses">
        <div class="addr-box">
            <h4>Bill To / Ship To</h4>
            <p><strong><?= sanitize($header["company"]) ?></strong></p>
            <?php if ($header["co_address"]): ?><p><?= nl2br(sanitize($header["co_address"])) ?></p><?php endif; ?>
            <?php if ($header["co_mobile"]): ?><p>📞 <?= sanitize($header["co_mobile"]) ?></p><?php endif; ?>
        </div>
        <div class="addr-box">
            <h4>From</h4>
            <p><strong><?= sanitize($profile["company_name"] ?? "") ?></strong></p>
            <?php if ($profile["address"]): ?><p><?= nl2br(sanitize($profile["address"])) ?></p><?php endif; ?>
            <?php if ($profile["mobile"]): ?><p>📞 <?= sanitize($profile["mobile"]) ?></p><?php endif; ?>
        </div>
    </div>
    <table>
        <thead>
            <tr>
                <th style="width:36px">#</th>
                <th>Type</th>
                <th>Product / Group</th>
                <th style="text-align:right">Qty</th>
                <th>Unit</th>
                <th style="text-align:right">Pkg</th>
                <th>Pkg Unit</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $i => $item): ?>
            <tr>
                <td><?= $i + 1 ?></td>
                <td><?= $item["row_type"] === "group" ? "<span class=\"badge badge-green\">Group</span>" : "<span class=\"badge badge-blue\">Single</span>" ?></td>
                <td><?= sanitize($item["row_type"]===\"group" ? ($item["group_name"]??"""") : ($item["product_name"]??"""")) ?></td>
                <td class="num"><?= $item["qty"] ? number_format($item["qty"],3) : "—" ?></td>
                <td><?= sanitize($item["qty_uom"] ?? "—") ?></td>
                <td class="num"><?= $item["pkg"] ? number_format($item["pkg"],3) : "—" ?></td>
                <td><?= sanitize($item["pkg_uom"] ?? "—") ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
    <div class="totals-grid">
        <div class="totals-left">
            <h4>Quantity Summary</h4>
            <div class="total-row">
                <?php foreach ($qtyMap as $unit => $val): ?>
                    <div class="total-chip">
                        <div class="tc-label"><?= htmlspecialchars($unit) ?></div>
                        <div class="tc-value"><?= number_format($val,3) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($qtyMap)): ?><div class="total-chip"><div class="tc-value">—</div></div><?php endif; ?>
            </div>
        </div>
        <div class="totals-left" style="border-left:1px solid #ddd">
            <h4>Package Summary</h4>
            <div class="total-row">
                <?php foreach ($pkgMap as $unit => $val): ?>
                    <div class="total-chip">
                        <div class="tc-label"><?= htmlspecialchars($unit) ?></div>
                        <div class="tc-value"><?= number_format($val,3) ?></div>
                    </div>
                <?php endforeach; ?>
                <?php if (empty($pkgMap)): ?><div class="total-chip"><div class="tc-value">—</div></div><?php endif; ?>
            </div>
        </div>
    </div>
    <?php if ($header["note"]): ?>
    <div class="note-box">
        <h4>Notes / Remarks</h4>
        <p><?= nl2br(sanitize($header["note"])) ?></p>
    </div>
    <?php endif; ?>
    <div class="sig-row">
        <div class="sig-box"><div class="sig-line"></div><span>Prepared By</span></div>
        <div class="sig-box"><div class="sig-line"></div><span>Checked By</span></div>
        <div class="sig-box"><div class="sig-line"></div><span>Authorized By</span></div>
    </div>
    <div class="print-note">This is a computer-generated document. No signature required if printed via ERP system.</div>
</div>
<script>window.onload = () => { if (!window.location.search.includes("noprint")) window.print(); }</script>
</body>
</html>', 1);

-- Default Stock In Layout
INSERT IGNORE INTO `print_layouts` (`id`, `name`, `type`, `html_content`, `is_default`) VALUES
(2, 'Standard Receipt', 'stock_in', '<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Stock In #<?= $id ?></title>
<style>
  * { box-sizing:border-box; margin:0; padding:0; }
  body { font-family: "Segoe UI", Arial, sans-serif; font-size:13px; color:#111; background:#fff; padding:20px; }
  .print-header { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:20px; border-bottom:2px solid #111; padding-bottom:14px; }
  .company-info h2 { font-size:18px; font-weight:700; }
  .company-info p { font-size:11px; color:#555; margin-top:3px; }
  .doc-info { text-align:right; }
  .doc-info h3 { font-size:15px; font-weight:700; text-transform:uppercase; color:#2563eb; }
  .doc-info p { font-size:11px; color:#555; margin-top:3px; }
  .meta-row { display:grid; grid-template-columns:repeat(3,1fr); gap:10px; margin-bottom:18px; background:#f5f6f8; border-radius:6px; padding:10px; }
  .meta-item label { font-size:10px; text-transform:uppercase; letter-spacing:.06em; color:#888; }
  .meta-item p { font-weight:600; margin-top:2px; }
  table { width:100%; border-collapse:collapse; margin-bottom:14px; }
  th { background:#f0f1f3; text-align:left; font-size:11px; font-weight:600; text-transform:uppercase; letter-spacing:.04em; padding:8px 10px; border-bottom:1px solid #ddd; }
  td { padding:8px 10px; border-bottom:1px solid #eee; }
  tr:last-child td { border-bottom:none; }
  .badge { display:inline-block; padding:2px 7px; border-radius:999px; font-size:10px; font-weight:600; }
  .badge-blue { background:#dbeafe; color:#1d4ed8; }
  .badge-green{ background:#dcfce7; color:#15803d; }
  .totals-section { background:#f0f1f3; border-radius:6px; padding:12px 16px; display:flex; gap:24px; flex-wrap:wrap; }
  .total-item { display:flex; flex-direction:column; }
  .total-item span:first-child { font-size:10px; color:#888; text-transform:uppercase; letter-spacing:.05em; }
  .total-item span:last-child { font-size:15px; font-weight:700; }
  .print-footer { margin-top:30px; display:grid; grid-template-columns:1fr 1fr 1fr; gap:20px; }
  .sig-line { border-top:1px solid #999; padding-top:6px; font-size:11px; color:#666; text-align:center; }
  @media print { body { padding:0; } }
</style>
</head>
<body>
<div class="print-header">
  <div class="company-info">
    <?php if (!empty($profile["logo"])): ?>
      <img src="<?= UPLOAD_URL . $profile["logo"] ?>" style="height:48px;object-fit:contain;margin-bottom:6px" alt="Logo">
    <?php endif; ?>
    <h2><?= sanitize($profile["company_name"] ?? "Company") ?></h2>
    <?php if ($profile["address"]): ?><p><?= sanitize($profile["address"]) ?></p><?php endif; ?>
    <?php if ($profile["mobile"]): ?><p>📞 <?= sanitize($profile["mobile"]) ?></p><?php endif; ?>
    <?php if ($profile["email"]): ?><p>✉️ <?= sanitize($profile["email"]) ?></p><?php endif; ?>
  </div>
  <div class="doc-info">
    <h3>Stock In Receipt</h3>
    <p><strong>#<?= str_pad($id, 6, "0", STR_PAD_LEFT) ?></strong></p>
    <p>Print date: <?= date("Y-m-d H:i") ?></p>
  </div>
</div>
<div class="meta-row">
  <div class="meta-item"><label>Date</label><p><?= $header["date"] ?></p></div>
  <div class="meta-item"><label>Shift</label><p><?= ucfirst($header["shift"]) ?></p></div>
  <div class="meta-item"><label>MFG</label><p><?= sanitize($header["mfg"]) ?></p></div>
</div>
<table>
  <thead><tr>
    <th>#</th><th>Type</th><th>Product / Group</th><th>Qty</th><th>Qty Unit</th><th>Pkg</th><th>Pkg Unit</th>
  </tr></thead>
  <tbody>
    <?php foreach ($items as $i => $item): ?>
    <tr>
      <td><?= $i + 1 ?></td>
      <td><?= $item["row_type"] === "group" ? "<span class=\"badge badge-green\">Group</span>" : "<span class=\"badge badge-blue\">Single</span>" ?></td>
      <td><?= sanitize($item["row_type"]===\"group" ? $item["group_name"] : $item["product_name"]) ?></td>
      <td><?= $item["qty"] ?: "—" ?></td>
      <td><?= sanitize($item["qty_uom"] ?? "—") ?></td>
      <td><?= $item["pkg"] ?: "—" ?></td>
      <td><?= sanitize($item["pkg_uom"] ?? "—") ?></td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<div class="totals-section">
  <?php foreach ($qtyMap as $unit => $val): ?>
    <div class="total-item"><span>Total Qty (<?= htmlspecialchars($unit) ?>)</span><span><?= number_format($val, 3) ?></span></div>
  <?php endforeach; ?>
  <?php foreach ($pkgMap as $unit => $val): ?>
    <div class="total-item"><span>Total Pkg (<?= htmlspecialchars($unit) ?>)</span><span><?= number_format($val, 3) ?></span></div>
  <?php endforeach; ?>
</div>
<div class="print-footer">
  <div class="sig-line">Prepared By</div>
  <div class="sig-line">Checked By</div>
  <div class="sig-line">Authorized By</div>
</div>
<script>window.onload = () => window.print();</script>
</body>
</html>', 0);

