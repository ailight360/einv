# Billing System with Due Collection & Party Statements

## Overview
A complete billing and accounts receivable system integrated with Stock Out functionality.

## Features Implemented

### 1. **Billing System**
- Add rates to stock out items
- Automatic amount calculation (Qty × Rate)
- Invoice generation from stock out records
- Grand total calculation on printed invoices

### 2. **Customer Ledger**
- Track all customer transactions (invoices, payments, credit notes)
- Running balance calculation
- Debit/Credit accounting system
- Automatic ledger entry when stock out is saved

### 3. **Payment Collections**
- Record customer payments
- Multiple payment methods (Cash, Bank Transfer, Cheque, Online, Other)
- Cheque number and bank name tracking
- Edit and delete payment records
- Payment history with filtering

### 4. **Party Statements**
- Generate account statements for any customer
- Date range filtering
- Shows all transactions with running balance
- Print-ready statement format
- Total debits, credits, and closing balance

## Database Changes

### New Table: `customer_ledger`
```sql
CREATE TABLE customer_ledger (
    id INT(11) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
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
    FOREIGN KEY (company_id) REFERENCES companies(id)
);
```

### Modified Table: `stock_out_items`
Added columns:
- `rate` DECIMAL(12,2) - Unit price
- `amount` DECIMAL(12,2) - Total amount (qty × rate)

## Files Created/Modified

### New Files
1. `/workspace/modules/payments/index.php` - Payment management UI
2. `/workspace/modules/payments/ajax_payments.php` - Payment API endpoints
3. `/workspace/migration_add_billing.php` - Database migration script
4. `/workspace/BILLING_SYSTEM_README.md` - This documentation

### Modified Files
1. `/workspace/database.sql` - Added customer_ledger table schema
2. `/workspace/modules/stock_out/ajax_stock_out.php` - Auto-create ledger entries
3. `/workspace/modules/stock_out/add.php` - Added rate/amount fields
4. `/workspace/modules/stock_out/print.php` - Show rates and amounts in invoice
5. `/workspace/includes/header.php` - Added Payments menu item

## How to Use

### Migration
Run the migration script to add new columns and tables:
```bash
php migration_add_billing.php
```

Or manually execute the SQL in `database.sql`

### Creating an Invoice (Stock Out)
1. Go to Stock Out → Add New
2. Select company and date
3. Add products with quantities
4. Enter **Rate** per unit for each item
5. Amount is auto-calculated
6. Save - Invoice automatically added to customer ledger

### Recording Payments
1. Go to **Payments & Collections** menu
2. Click "Add Payment"
3. Select customer (company)
4. Enter payment amount and date
5. Choose payment method
6. Add cheque/bank details if applicable
7. Save - Customer balance updates automatically

### Viewing Ledger
- Filter by company, transaction type, or date range
- See all invoices, payments, and running balances
- Paginated view (20 records per page)

### Generating Party Statement
1. Go to Payments & Collections
2. Scroll to "Party Statements" section
3. Select company
4. Set date range (optional)
5. Click "Generate Statement"
6. View modal with full statement
7. Click "Print Statement" to print

## Workflow Example

1. **Create Sale**: Stock Out #100 for Company A, Amount: $1000
   - Ledger: Debit $1000, Balance: $1000

2. **Receive Payment**: Payment of $600 from Company A
   - Ledger: Credit $600, Balance: $400 (due)

3. **Generate Statement**: Shows both transactions with $400 outstanding

## Key Features

✅ Automatic invoice creation in ledger  
✅ Real-time balance calculation  
✅ Payment method tracking  
✅ Cheque and bank details  
✅ Editable/deletable payments  
✅ Date-range filtered statements  
✅ Print-ready invoices and statements  
✅ Pagination for large datasets  
✅ Responsive mobile-friendly design  

## Security Notes
- All payment operations require login
- AJAX endpoints validate authentication
- SQL injection prevention with prepared statements
- Transaction rollback on errors

## Future Enhancements (Optional)
- Partial payment allocation to specific invoices
- Aging reports (30/60/90 days overdue)
- Email statements to customers
- Multi-currency support
- Discount handling
- Tax calculations
