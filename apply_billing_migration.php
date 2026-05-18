<?php
/**
 * Migration script to add rate and amount columns to stock_out_items table
 * Run this once on existing databases
 */

require_once __DIR__ . '/includes/config.php';

try {
    $pdo = db();
    
    // Check if columns already exist
    $cols = $pdo->query("SHOW COLUMNS FROM stock_out_items LIKE 'rate'")->fetchAll();
    if (empty($cols)) {
        echo "Adding 'rate' column...\n";
        $pdo->exec("ALTER TABLE stock_out_items ADD COLUMN rate DECIMAL(12,2) DEFAULT 0 AFTER pkg_uom_id");
        echo "✓ 'rate' column added\n";
    } else {
        echo "✓ 'rate' column already exists\n";
    }
    
    $cols = $pdo->query("SHOW COLUMNS FROM stock_out_items LIKE 'amount'")->fetchAll();
    if (empty($cols)) {
        echo "Adding 'amount' column...\n";
        $pdo->exec("ALTER TABLE stock_out_items ADD COLUMN amount DECIMAL(12,2) DEFAULT 0 AFTER rate");
        echo "✓ 'amount' column added\n";
    } else {
        echo "✓ 'amount' column already exists\n";
    }
    
    // Create indexes
    echo "Creating indexes...\n";
    try {
        $pdo->exec("CREATE INDEX idx_soi_rate ON stock_out_items(rate)");
        echo "✓ Index on rate created\n";
    } catch (Exception $e) {
        echo "ℹ Index on rate may already exist\n";
    }
    
    try {
        $pdo->exec("CREATE INDEX idx_soi_amount ON stock_out_items(amount)");
        echo "✓ Index on amount created\n";
    } catch (Exception $e) {
        echo "ℹ Index on amount may already exist\n";
    }
    
    echo "\n✅ Migration completed successfully!\n";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
