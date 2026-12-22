-- 0004_unset_shop_terms: a shop must not promise free delivery or cash on
-- delivery until its seller says so.
--
-- delivery_fee NULL = the seller has not set a charge ("the shop will confirm");
-- 0 = the seller chose free delivery. Same meaning on orders.
--
-- Idempotent: MODIFY to the same definition is a no-op, and the UPDATE only
-- touches sellers who never saved their settings (saving always fills city,
-- with '' when left blank).

ALTER TABLE vendors
  MODIFY COLUMN delivery_fee DECIMAL(10,2) DEFAULT NULL,
  MODIFY COLUMN cod_enabled  TINYINT(1)    NOT NULL DEFAULT 0;

ALTER TABLE orders
  MODIFY COLUMN delivery_fee DECIMAL(10,2) DEFAULT NULL;

UPDATE vendors SET delivery_fee = NULL, cod_enabled = 0
 WHERE city IS NULL AND upi_id IS NULL AND delivery_fee = 0;
