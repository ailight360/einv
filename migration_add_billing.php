<?php
require_once 'includes/config.php';

echo "Starting billing system migration...\n\n";

try {
    // Check if columns already exist
    $stmt = $pdo->query("SHOW COLUMNS FROM stock_out_items LIKE 'rate'");
    if ($stmt->rowCount() == 0) {
        echo "Adding 'rate' column to stock_out_items table...\n";
        $pdo->exec("ALTER TABLE stock_out_items ADD COLUMN rate DECIMAL(12,2) DEFAULT 0 AFTER pkg_uom_id");
        echo "✓ Column 'rate' added successfully\n";
    } else {
        echo "Column 'rate' already exists\n";
    }
    
    $stmt = $pdo->query("SHOW COLUMNS FROM stock_out_items LIKE 'amount'");
    if ($stmt->rowCount() == 0) {
        echo "Adding 'amount' column to stock_out_items table...\n";
        $pdo->exec("ALTER TABLE stock_out_items ADD COLUMN amount DECIMAL(12,2) DEFAULT 0 AFTER rate");
        echo "✓ Column 'amount' added successfully\n";
    } else {
        echo "Column 'amount' already exists\n";
    }
    
    // Check if customer_ledger table exists
    $stmt = $pdo->query("SHOW TABLES LIKE 'customer_ledger'");
    if ($stmt->rowCount() == 0) {
        echo "\nCreating customer_ledger table...\n";
        $pdo->exec("
            CREATE TABLE IF NOT EXISTS customer_ledger (
                id INT(11) UNSIGNED NOT NULL AUTO_INCREMENT,
                company_id INT(11) UNSIGNED NOT NULL,
                date DATE NOT NULL,
                type ENUM('invoice','payment','credit_note') NOT NULL,
                reference_id INT(11) UNSIGNED,
                reference_no VARCHAR(80),
                debit DECIMAL(12,2) DEFAULT 0,
                credit DECIMAL(12,2) DEFAULT 0,
                balance DECIMAL(12,2) DEFAULT 0,
                remarks TEXT,
                payment_method ENUM('cash','bank_transfer','cheque','online','other'),
                cheque_no VARCHAR(50),
                bank_name VARCHAR(100),
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY fk_cl_company (company_id),
                FOREIGN KEY (company_id) REFERENCES companies(id) ON DELETE RESTRICT
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");
        echo "✓ Table 'customer_ledger' created successfully\n";
    } else {
        echo "Table 'customer_ledger' already exists\n";
    }
    
    echo "\n✅ Migration completed successfully!\n";
    
} catch (PDOException $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}
