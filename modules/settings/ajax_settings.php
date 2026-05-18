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

    // ── Appearance ──────────────────────────────────────────
    case 'save_appearance':
      $allowed_themes  = ['light', 'dark', 'auto'];
      $allowed_layouts = ['auto', 'desktop', 'tablet', 'mobile'];
      $theme   = in_array($_POST['theme'],  $allowed_themes)  ? $_POST['theme']  : 'light';
      $accent  = preg_match('/^#[0-9a-fA-F]{3,8}$/', $_POST['accent_color'] ?? '') ? $_POST['accent_color'] : '#2563eb';
      $layout  = in_array($_POST['layout'], $allowed_layouts) ? $_POST['layout'] : 'auto';
      set_setting('theme',        $theme);
      set_setting('accent_color', $accent);
      set_setting('layout',       $layout);
      json_response(['success' => true]);
      break;

    case 'set':
      $key   = preg_replace('/[^a-z_]/', '', $_POST['key'] ?? '');
      $value = trim($_POST['value'] ?? '');
      if ($key) set_setting($key, $value);
      json_response(['success' => true]);
      break;

    // ── Company Profile ──────────────────────────────────────
    case 'save_profile':
      $name    = trim($_POST['company_name'] ?? '');
      $address = trim($_POST['address'] ?? '');
      $mobile  = trim($_POST['mobile'] ?? '');
      $email   = filter_var(trim($_POST['email'] ?? ''), FILTER_SANITIZE_EMAIL);
      $logo    = null;

      if (!empty($_FILES['logo']['tmp_name'])) {
        $ext   = strtolower(pathinfo($_FILES['logo']['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['jpg','jpeg','png','gif','webp','svg'];
        if (!in_array($ext, $allowed_ext)) json_response(['success'=>false,'error'=>'Invalid image type'], 422);
        if ($_FILES['logo']['size'] > 2 * 1024 * 1024) json_response(['success'=>false,'error'=>'Image too large (max 2MB)'], 422);
        $filename = 'logo_' . time() . '.' . $ext;
        if (!is_dir(UPLOAD_DIR)) mkdir(UPLOAD_DIR, 0755, true);
        move_uploaded_file($_FILES['logo']['tmp_name'], UPLOAD_DIR . $filename);
        $logo = $filename;
      }

      $sql = 'UPDATE company_profile SET company_name=?, address=?, mobile=?, email=?' .
             ($logo ? ', logo=?' : '') . ' WHERE id=1';
      $params = [$name, $address, $mobile, $email];
      if ($logo) $params[] = $logo;
      db()->prepare($sql)->execute($params);
      json_response(['success' => true]);
      break;

    // ── Dropdown ─────────────────────────────────────────────
    case 'add_dropdown':
      $valid_types = ['product','mfg','qty_uom','pkg_uom','sources'];
      $type  = in_array($_POST['type'], $valid_types) ? $_POST['type'] : null;
      $value = trim($_POST['value'] ?? '');
      if (!$type || !$value) json_response(['success'=>false,'error'=>'Missing fields'], 422);
      $stmt = db()->prepare('INSERT INTO dropdown_values (type, value) VALUES (?,?)');
      $stmt->execute([$type, $value]);
      json_response(['success' => true, 'id' => db()->lastInsertId()]);
      break;

    case 'delete_dropdown':
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      // Check if used
      $used = db()->prepare('SELECT COUNT(*) FROM stock_in_items WHERE product_id=? OR qty_uom_id=? OR pkg_uom_id=?');
      $used->execute([$id,$id,$id]);
      if ($used->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Value is in use by Stock In records'], 422);
      $used2 = db()->prepare('SELECT COUNT(*) FROM stock_out_items WHERE product_id=? OR qty_uom_id=? OR pkg_uom_id=?');
      $used2->execute([$id,$id,$id]);
      if ($used2->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Value is in use by Stock Out records'], 422);
      db()->prepare('DELETE FROM dropdown_values WHERE id=?')->execute([$id]);
      json_response(['success' => true]);
      break;

    // ── Group Products ────────────────────────────────────────
    case 'add_group':
      $name = trim($_POST['name'] ?? '');
      $p1   = (int)($_POST['product1_id'] ?? 0);
      $p2   = (int)($_POST['product2_id'] ?? 0);
      if (!$name || !$p1 || !$p2 || $p1 === $p2)
        json_response(['success'=>false,'error'=>'Invalid data'], 422);
      $stmt = db()->prepare('INSERT INTO group_products (name, product1_id, product2_id) VALUES (?,?,?)');
      $stmt->execute([$name, $p1, $p2]);
      json_response(['success' => true, 'id' => db()->lastInsertId()]);
      break;

    case 'delete_group':
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      // Check usage
      $used = db()->prepare('SELECT COUNT(*) FROM stock_in_items WHERE group_id=?');
      $used->execute([$id]);
      if ($used->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Group is in use by Stock In records'], 422);
      db()->prepare('DELETE FROM group_products WHERE id=?')->execute([$id]);
      json_response(['success' => true]);
      break;

    // ── Companies ─────────────────────────────────────────────
    case 'add_company':
      $name    = trim($_POST['name'] ?? '');
      $mobile  = trim($_POST['mobile'] ?? '');
      $address = trim($_POST['address'] ?? '');
      $remarks = trim($_POST['remarks'] ?? '');
      if (!$name) json_response(['success'=>false,'error'=>'Name required'], 422);
      $stmt = db()->prepare('INSERT INTO companies (name, mobile, address, remarks) VALUES (?,?,?,?)');
      $stmt->execute([$name, $mobile, $address, $remarks]);
      json_response(['success' => true, 'id' => db()->lastInsertId()]);
      break;

    case 'edit_company':
      $id      = (int)($_POST['id'] ?? 0);
      $name    = trim($_POST['name'] ?? '');
      $mobile  = trim($_POST['mobile'] ?? '');
      $address = trim($_POST['address'] ?? '');
      $remarks = trim($_POST['remarks'] ?? '');
      if (!$id || !$name) json_response(['success'=>false,'error'=>'Invalid data'], 422);
      db()->prepare('UPDATE companies SET name=?,mobile=?,address=?,remarks=? WHERE id=?')
          ->execute([$name, $mobile, $address, $remarks, $id]);
      json_response(['success' => true]);
      break;

    case 'delete_company':
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      $used = db()->prepare('SELECT COUNT(*) FROM stock_out WHERE company_id=?');
      $used->execute([$id]);
      if ($used->fetchColumn() > 0) json_response(['success'=>false,'error'=>'Company has Stock Out records'], 422);
      db()->prepare('DELETE FROM companies WHERE id=?')->execute([$id]);
      json_response(['success' => true]);
      break;

    case 'list_companies':
      $rows = db()->query('SELECT * FROM companies ORDER BY name')->fetchAll();
      json_response(['success' => true, 'rows' => $rows]);
      break;

    case 'list_layouts':
      $type = in_array($_GET['type'] ?? '', ['stock_in', 'stock_out']) ? $_GET['type'] : null;
      if (!$type) json_response(['success'=>false,'error'=>'Invalid type'], 422);
      $layouts = db()->prepare('SELECT id, name, type, is_default FROM print_layouts WHERE type=? ORDER BY is_default DESC, name');
      $layouts->execute([$type]);
      json_response(['success' => true, 'layouts' => $layouts->fetchAll()]);
      break;

    // ── Print Layouts ─────────────────────────────────────────
    case 'add_layout':
      $name = trim($_POST['name'] ?? '');
      $type = in_array($_POST['type'], ['stock_in', 'stock_out']) ? $_POST['type'] : null;
      $content = trim($_POST['html_content'] ?? '');
      if (!$name || !$type || !$content) json_response(['success'=>false,'error'=>'Missing fields'], 422);
      $stmt = db()->prepare('INSERT INTO print_layouts (name, type, html_content) VALUES (?,?,?)');
      $stmt->execute([$name, $type, $content]);
      json_response(['success' => true, 'id' => db()->lastInsertId()]);
      break;

    case 'edit_layout':
      $id = (int)($_POST['id'] ?? 0);
      $name = trim($_POST['name'] ?? '');
      $content = trim($_POST['html_content'] ?? '');
      if (!$id || !$name || !$content) json_response(['success'=>false,'error'=>'Invalid data'], 422);
      db()->prepare('UPDATE print_layouts SET name=?, html_content=? WHERE id=?')
          ->execute([$name, $content, $id]);
      json_response(['success' => true]);
      break;

    case 'set_default_layout':
      $id = (int)($_POST['id'] ?? 0);
      $type = in_array($_POST['type'], ['stock_in', 'stock_out']) ? $_POST['type'] : null;
      if (!$id || !$type) json_response(['success'=>false,'error'=>'Invalid data'], 422);
      db()->beginTransaction();
      db()->prepare('UPDATE print_layouts SET is_default=0 WHERE type=?')->execute([$type]);
      db()->prepare('UPDATE print_layouts SET is_default=1 WHERE id=? AND type=?')->execute([$id, $type]);
      db()->commit();
      json_response(['success' => true]);
      break;

    case 'delete_layout':
      $id = (int)($_POST['id'] ?? 0);
      if (!$id) json_response(['success'=>false,'error'=>'Invalid ID'], 422);
      $layout = db()->prepare('SELECT * FROM print_layouts WHERE id=?')->execute([$id]);
      $layout = $layout->fetch();
      if (!$layout) json_response(['success'=>false,'error'=>'Layout not found'], 404);
      // Check if it's the last layout of its type
      $count = db()->prepare('SELECT COUNT(*) FROM print_layouts WHERE type=?');
      $count->execute([$layout['type']]);
      if ($count->fetchColumn() <= 1) json_response(['success'=>false,'error'=>'Cannot delete the last layout'], 422);
      db()->prepare('DELETE FROM print_layouts WHERE id=?')->execute([$id]);
      json_response(['success' => true]);
      break;

    default:
      json_response(['success' => false, 'error' => 'Unknown action'], 400);
  }
} catch (PDOException $e) {
  json_response(['success' => false, 'error' => 'DB Error: ' . $e->getMessage()], 500);
}
