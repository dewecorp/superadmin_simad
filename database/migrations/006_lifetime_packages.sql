-- Model penjualan paket: langganan berkala atau jual putus (lifetime).
-- Paket jual putus memakai perpetual_price, lisensi berakhir 9999-12-31, dan
-- hak update mengikuti perpetual_update_entitlement.

ALTER TABLE packages
    ADD COLUMN sale_model VARCHAR(20) NOT NULL DEFAULT 'subscription' AFTER code,
    ADD COLUMN perpetual_update_entitlement VARCHAR(20) NOT NULL DEFAULT 'included' AFTER update_upgrade_price,
    ADD INDEX idx_packages_sale_model (sale_model);

ALTER TABLE subscriptions
    ADD COLUMN billing_model VARCHAR(20) NOT NULL DEFAULT 'subscription' AFTER package_id,
    ADD INDEX idx_subscriptions_billing_model (billing_model);
