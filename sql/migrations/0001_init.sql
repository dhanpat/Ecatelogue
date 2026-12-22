-- 0001_init: baseline schema (vendors, categories, products, product_images).
-- Idempotent: safe to run on a DB that already has these tables.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS vendors (
  id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
  slug            VARCHAR(60)  NOT NULL,
  name            VARCHAR(120) NOT NULL,
  tagline         VARCHAR(200) DEFAULT NULL,
  email           VARCHAR(150) NOT NULL,
  phone           VARCHAR(20)  DEFAULT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  address         VARCHAR(500) DEFAULT NULL,
  logo_path       VARCHAR(255) DEFAULT NULL,
  accent_color    VARCHAR(10)  DEFAULT '#4F76D8',
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  created_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_vendor_slug  (slug),
  UNIQUE KEY uq_vendor_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vendor_id  INT UNSIGNED NOT NULL,
  name       VARCHAR(80)  NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_categories_vendor (vendor_id),
  CONSTRAINT fk_categories_vendor FOREIGN KEY (vendor_id) REFERENCES vendors(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS products (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
  vendor_id    INT UNSIGNED NOT NULL,
  category_id  INT UNSIGNED DEFAULT NULL,
  name         VARCHAR(200) NOT NULL,
  description  TEXT         DEFAULT NULL,
  price        DECIMAL(10,2) NOT NULL DEFAULT 0,
  mrp          DECIMAL(10,2) NOT NULL DEFAULT 0,
  sizes_csv    VARCHAR(200) DEFAULT 'Free Size',
  in_stock     TINYINT(1)   NOT NULL DEFAULT 1,
  placeholder_color VARCHAR(10) DEFAULT '#C0B0D0',
  created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_products_vendor (vendor_id),
  KEY idx_products_category (category_id),
  CONSTRAINT fk_products_vendor   FOREIGN KEY (vendor_id)   REFERENCES vendors(id)    ON DELETE CASCADE,
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS product_images (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  product_id INT UNSIGNED NOT NULL,
  path       VARCHAR(255) NOT NULL,
  sort_order INT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (id),
  KEY idx_images_product (product_id),
  CONSTRAINT fk_images_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
