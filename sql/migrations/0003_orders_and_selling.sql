-- 0003_orders_and_selling: order book, UPI details, delivery rules, coupons,
-- store pause, and daily view counters.
--
-- Idempotent: the ALTER is a single atomic statement guarded by a column
-- check; every CREATE uses IF NOT EXISTS.

SET @has_col := (
  SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vendors' AND COLUMN_NAME = 'upi_id'
);

SET @ddl := IF(@has_col = 0,
  'ALTER TABLE vendors
     ADD COLUMN city                VARCHAR(80)   DEFAULT NULL,
     ADD COLUMN about               TEXT          DEFAULT NULL,
     ADD COLUMN dispatch_note       VARCHAR(160)  DEFAULT NULL,
     ADD COLUMN returns_note        VARCHAR(300)  DEFAULT NULL,
     ADD COLUMN instagram           VARCHAR(60)   DEFAULT NULL,
     ADD COLUMN upi_id              VARCHAR(100)  DEFAULT NULL,
     ADD COLUMN upi_name            VARCHAR(100)  DEFAULT NULL,
     ADD COLUMN delivery_fee        DECIMAL(10,2) NOT NULL DEFAULT 0,
     ADD COLUMN free_delivery_above DECIMAL(10,2) DEFAULT NULL,
     ADD COLUMN min_order           DECIMAL(10,2) NOT NULL DEFAULT 0,
     ADD COLUMN cod_enabled         TINYINT(1)    NOT NULL DEFAULT 1,
     ADD COLUMN is_paused           TINYINT(1)    NOT NULL DEFAULT 0,
     ADD COLUMN pause_note          VARCHAR(160)  DEFAULT NULL,
     ADD COLUMN order_seq           INT UNSIGNED  NOT NULL DEFAULT 0',
  'SELECT 1');

PREPARE stmt FROM @ddl;

EXECUTE stmt;

DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS orders (
  id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  vendor_id      INT UNSIGNED  NOT NULL,
  number         INT UNSIGNED  NOT NULL,
  token          CHAR(24)      NOT NULL,
  status         VARCHAR(12)   NOT NULL DEFAULT 'new',
  cust_name      VARCHAR(120)  NOT NULL,
  cust_phone     VARCHAR(20)   NOT NULL,
  cust_email     VARCHAR(150)  DEFAULT NULL,
  cust_address   VARCHAR(500)  NOT NULL,
  cust_city      VARCHAR(80)   NOT NULL,
  cust_pin       VARCHAR(10)   NOT NULL,
  cust_note      VARCHAR(500)  DEFAULT NULL,
  pay_method     VARCHAR(8)    NOT NULL DEFAULT 'later',
  pay_status     VARCHAR(8)    NOT NULL DEFAULT 'unpaid',
  pay_ref        VARCHAR(40)   DEFAULT NULL,
  subtotal       DECIMAL(10,2) NOT NULL,
  discount       DECIMAL(10,2) NOT NULL DEFAULT 0,
  coupon_code    VARCHAR(20)   DEFAULT NULL,
  delivery_fee   DECIMAL(10,2) NOT NULL DEFAULT 0,
  total          DECIMAL(10,2) NOT NULL,
  courier        VARCHAR(60)   DEFAULT NULL,
  tracking_no    VARCHAR(60)   DEFAULT NULL,
  created_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at     DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_orders_token  (token),
  UNIQUE KEY uq_orders_number (vendor_id, number),
  KEY idx_orders_status (vendor_id, status, created_at),
  CONSTRAINT fk_orders_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Name, price and photo are copied onto the line so an order still reads
-- correctly after the product is edited or deleted.
CREATE TABLE IF NOT EXISTS order_items (
  id          INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  order_id    INT UNSIGNED  NOT NULL,
  product_id  INT UNSIGNED  DEFAULT NULL,
  name        VARCHAR(200)  NOT NULL,
  size        VARCHAR(40)   NOT NULL DEFAULT '',
  type        VARCHAR(40)   NOT NULL DEFAULT '',
  price       DECIMAL(10,2) NOT NULL,
  qty         INT UNSIGNED  NOT NULL,
  image       VARCHAR(255)  DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_items_order (order_id),
  CONSTRAINT fk_items_order   FOREIGN KEY (order_id)   REFERENCES orders(id)   ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coupons (
  id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,
  vendor_id    INT UNSIGNED  NOT NULL,
  code         VARCHAR(20)   NOT NULL,
  kind         VARCHAR(8)    NOT NULL DEFAULT 'percent',
  value        DECIMAL(10,2) NOT NULL,
  max_discount DECIMAL(10,2) DEFAULT NULL,
  min_order    DECIMAL(10,2) NOT NULL DEFAULT 0,
  expires_on   DATE          DEFAULT NULL,
  use_limit    INT UNSIGNED  DEFAULT NULL,
  used_count   INT UNSIGNED  NOT NULL DEFAULT 0,
  is_active    TINYINT(1)    NOT NULL DEFAULT 1,
  created_at   DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_coupon_code (vendor_id, code),
  CONSTRAINT fk_coupons_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- product_id 0 = a visit to the store itself.
CREATE TABLE IF NOT EXISTS store_views (
  vendor_id   INT UNSIGNED NOT NULL,
  day         DATE         NOT NULL,
  product_id  INT UNSIGNED NOT NULL DEFAULT 0,
  views       INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (vendor_id, day, product_id),
  CONSTRAINT fk_views_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
