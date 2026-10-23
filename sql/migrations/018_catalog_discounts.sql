-- ============================================================
-- Migration 018: multi-category products, per-option photo galleries, quantity discounts,
--                cart-wide discount rules, optional weight
-- Idempotent. Applied automatically on the first request after deploy.
-- ============================================================

CREATE TABLE IF NOT EXISTS product_categories (
  product_id INT NOT NULL,
  category_id INT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  PRIMARY KEY (product_id, category_id),
  KEY idx_pc_category (category_id),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO product_categories (product_id, category_id) SELECT id, category_id FROM products WHERE category_id IS NOT NULL;

CREATE TABLE IF NOT EXISTS product_option_images (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  kind ENUM('color','size','custom') NOT NULL,
  owner_name VARCHAR(80) NOT NULL,
  image_path VARCHAR(255) NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  KEY idx_poi_owner (product_id, kind, owner_name),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS product_qty_discounts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  min_qty INT NOT NULL,
  type ENUM('percent','fixed') NOT NULL DEFAULT 'percent',
  value DECIMAL(10,2) NOT NULL DEFAULT 0,
  UNIQUE KEY uniq_qty_tier (product_id, min_qty),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cart_discount_rules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  min_qty INT NOT NULL DEFAULT 0,
  min_subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
  reward ENUM('free_shipping','percent','fixed') NOT NULL DEFAULT 'free_shipping',
  value DECIMAL(10,2) NOT NULL DEFAULT 0,
  starts_at DATETIME DEFAULT NULL,
  expires_at DATETIME DEFAULT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

ALTER TABLE products MODIFY weight_grams INT DEFAULT NULL;

ALTER TABLE orders ADD COLUMN IF NOT EXISTS cart_discount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER discount;

ALTER TABLE orders ADD COLUMN IF NOT EXISTS cart_discount_label VARCHAR(190) DEFAULT NULL
