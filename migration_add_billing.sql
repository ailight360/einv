-- Migration: Add billing fields to stock_out_items
-- Run this on existing databases to add rate and amount columns

ALTER TABLE `stock_out_items` 
ADD COLUMN IF NOT EXISTS `rate` DECIMAL(12,2) DEFAULT 0 AFTER `pkg_uom_id`,
ADD COLUMN IF NOT EXISTS `amount` DECIMAL(12,2) DEFAULT 0 AFTER `rate`;

-- Add index for better performance on amount calculations
CREATE INDEX IF NOT EXISTS idx_soi_rate ON stock_out_items(rate);
CREATE INDEX IF NOT EXISTS idx_soi_amount ON stock_out_items(amount);
