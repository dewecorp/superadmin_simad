ALTER TABLE invoices
    ADD COLUMN invoice_type VARCHAR(20) NOT NULL DEFAULT 'custom' AFTER invoice_number,
    ADD COLUMN period_start DATE NULL AFTER subscription_id,
    ADD COLUMN period_end DATE NULL AFTER period_start;

CREATE INDEX idx_invoices_type ON invoices (invoice_type);
