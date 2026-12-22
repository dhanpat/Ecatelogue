-- 0002_variants: per-(size, type) pricing & inventory.
--
-- Adds:
--   • products.types_csv  — comma-separated type options for the product
--                           (parallel to sizes_csv; e.g. "Cotton, Silk, Linen")
--   • product_variants    — one row per (product, size, type) combination
--                           that the vendor has chosen to sell. Missing
--                           combos are treated as "not available".
--
-- Variants are OPTIONAL. A product with no variant rows falls back to its
-- base price/mrp/in_stock and the storefront behaves as before. As soon as
-- the vendor saves at least one variant, the storefront switches to
-- variant-driven pricing for that product.
--
-- Idempotent: safe to re-run.

-- types_csv on products (mirrors sizes_csv)
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME   = 'products'
     AND COLUMN_NAME  = 'types_csv'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE products ADD COLUMN types_csv VARCHAR(200) DEFAULT NULL AFTER sizes_csv',
  'SELECT 1');
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS product_variants (
  id          INT UNSIGNED   NOT NULL AUTO_INCREMENT,
  product_id  INT UNSIGNED   NOT NULL,
  size        VARCHAR(40)    NOT NULL DEFAULT '',
  type        VARCHAR(40)    NOT NULL DEFAULT '',
  price       DECIMAL(10,2)  NOT NULL,
  mrp         DECIMAL(10,2)  DEFAULT NULL,
  in_stock    TINYINT(1)     NOT NULL DEFAULT 1,
  sort_order  INT UNSIGNED   NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  UNIQUE KEY uq_variant_combo (product_id, size, type),
  KEY idx_variant_product (product_id),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id)
    REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
