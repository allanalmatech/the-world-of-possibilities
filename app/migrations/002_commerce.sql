-- Catalogue, stock, cart, orders, payments, fulfilment
CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, type ENUM('book','merch','digital') NOT NULL, slug VARCHAR(120) NOT NULL UNIQUE, title VARCHAR(190) NOT NULL,
  subtitle VARCHAR(190) NOT NULL DEFAULT '', summary TEXT NOT NULL, description MEDIUMTEXT NOT NULL, status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
  featured TINYINT NOT NULL DEFAULT 0, option_names JSON NOT NULL, tax_class VARCHAR(30) NOT NULL DEFAULT 'standard', seo_title VARCHAR(190) NOT NULL DEFAULT '',
  seo_description VARCHAR(300) NOT NULL DEFAULT '', is_sample TINYINT NOT NULL DEFAULT 0, lock_version INT UNSIGNED NOT NULL DEFAULT 1, published_on DATE NULL,
  created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, KEY (status, type, published_on), FULLTEXT KEY ft (title, subtitle, summary));
CREATE TABLE book_details (
  product_id INT UNSIGNED PRIMARY KEY, author VARCHAR(190) NOT NULL DEFAULT '', illustrator VARCHAR(190) NOT NULL DEFAULT '', audience VARCHAR(60) NOT NULL DEFAULT '',
  age_min TINYINT UNSIGNED NULL, age_max TINYINT UNSIGNED NULL, page_count SMALLINT UNSIGNED NULL, language VARCHAR(40) NOT NULL DEFAULT '', publisher VARCHAR(120) NOT NULL DEFAULT '',
  KEY (age_min, age_max), KEY (author), FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE);
CREATE TABLE variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, sku VARCHAR(64) NOT NULL UNIQUE, options JSON NOT NULL, isbn VARCHAR(20) NOT NULL DEFAULT '',
  fulfilment ENUM('physical','digital','pod') NOT NULL DEFAULT 'physical', weight_g INT UNSIGNED NOT NULL DEFAULT 0, track_stock TINYINT NOT NULL DEFAULT 1,
  stock INT NOT NULL DEFAULT 0, reserved INT NOT NULL DEFAULT 0, low_stock INT NOT NULL DEFAULT 3, media_id INT UNSIGNED NULL, active TINYINT NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0,
  KEY (product_id, sort), FOREIGN KEY (product_id) REFERENCES products(id), FOREIGN KEY (media_id) REFERENCES media(id));
CREATE TABLE variant_prices (variant_id INT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL, amount INT UNSIGNED NOT NULL, compare_at INT UNSIGNED NULL, PRIMARY KEY (variant_id, currency),
  FOREIGN KEY (variant_id) REFERENCES variants(id) ON DELETE CASCADE);
CREATE TABLE product_media (product_id INT UNSIGNED NOT NULL, media_id INT UNSIGNED NOT NULL, sort INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, media_id),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE, FOREIGN KEY (media_id) REFERENCES media(id));
CREATE TABLE product_categories (product_id INT UNSIGNED NOT NULL, category_id INT UNSIGNED NOT NULL, PRIMARY KEY (product_id, category_id), KEY (category_id),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE, FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE CASCADE);
CREATE TABLE collections (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, slug VARCHAR(120) NOT NULL UNIQUE, name VARCHAR(120) NOT NULL, description TEXT NOT NULL, media_id INT UNSIGNED NULL,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft', is_sample TINYINT NOT NULL DEFAULT 0, sort INT NOT NULL DEFAULT 0, FOREIGN KEY (media_id) REFERENCES media(id));
CREATE TABLE product_collections (product_id INT UNSIGNED NOT NULL, collection_id INT UNSIGNED NOT NULL, sort INT NOT NULL DEFAULT 0, PRIMARY KEY (product_id, collection_id), KEY (collection_id),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE, FOREIGN KEY (collection_id) REFERENCES collections(id) ON DELETE CASCADE);
CREATE TABLE product_links (entity ENUM('article','video','product') NOT NULL, entity_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, sort INT NOT NULL DEFAULT 0,
  PRIMARY KEY (entity, entity_id, product_id), KEY (product_id), FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE);
CREATE TABLE stock_moves (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, variant_id INT UNSIGNED NOT NULL, delta INT NOT NULL, reason VARCHAR(40) NOT NULL, order_id INT UNSIGNED NULL,
  admin_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, KEY (variant_id, id), FOREIGN KEY (variant_id) REFERENCES variants(id));
CREATE TABLE digital_files (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, variant_id INT UNSIGNED NOT NULL, storage_name VARCHAR(80) NOT NULL UNIQUE, original_name VARCHAR(190) NOT NULL,
  mime VARCHAR(80) NOT NULL, bytes BIGINT UNSIGNED NOT NULL, current TINYINT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, KEY (variant_id, current), FOREIGN KEY (variant_id) REFERENCES variants(id));
CREATE TABLE carts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, token_hash CHAR(64) NOT NULL UNIQUE, customer_id INT UNSIGNED NULL UNIQUE, currency CHAR(3) NOT NULL, coupon_code VARCHAR(40) NOT NULL DEFAULT '',
  updated_at DATETIME NOT NULL, KEY (updated_at), FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE);
CREATE TABLE cart_items (cart_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NOT NULL, qty SMALLINT UNSIGNED NOT NULL, saved TINYINT NOT NULL DEFAULT 0, added_at DATETIME NOT NULL,
  PRIMARY KEY (cart_id, variant_id), FOREIGN KEY (cart_id) REFERENCES carts(id) ON DELETE CASCADE, FOREIGN KEY (variant_id) REFERENCES variants(id) ON DELETE CASCADE);
CREATE TABLE wishlist (customer_id INT UNSIGNED NOT NULL, product_id INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL, PRIMARY KEY (customer_id, product_id),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE, FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE);
CREATE TABLE coupons (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, code VARCHAR(40) NOT NULL UNIQUE, type ENUM('percent','fixed') NOT NULL, percent_bp INT UNSIGNED NOT NULL DEFAULT 0,
  amount INT UNSIGNED NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL DEFAULT '', min_subtotal INT UNSIGNED NOT NULL DEFAULT 0, collection_id INT UNSIGNED NULL, starts_at DATETIME NULL, ends_at DATETIME NULL,
  usage_limit INT UNSIGNED NULL, per_customer INT UNSIGNED NULL, active TINYINT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, FOREIGN KEY (collection_id) REFERENCES collections(id));
CREATE TABLE shipping_zones (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, countries JSON NOT NULL, sort INT NOT NULL DEFAULT 0);
CREATE TABLE shipping_rates (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, zone_id INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, currency CHAR(3) NOT NULL, amount INT UNSIGNED NOT NULL,
  free_over INT UNSIGNED NULL, max_weight_g INT UNSIGNED NULL, estimate VARCHAR(120) NOT NULL DEFAULT '', active TINYINT NOT NULL DEFAULT 1, sort INT NOT NULL DEFAULT 0, KEY (zone_id),
  FOREIGN KEY (zone_id) REFERENCES shipping_zones(id) ON DELETE CASCADE);
CREATE TABLE tax_rates (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, country CHAR(2) NOT NULL, tax_class VARCHAR(30) NOT NULL DEFAULT 'standard', name VARCHAR(60) NOT NULL, rate_bp INT UNSIGNED NOT NULL,
  on_shipping TINYINT NOT NULL DEFAULT 1, UNIQUE KEY (country, tax_class));
CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, number VARCHAR(20) NOT NULL UNIQUE, checkout_key CHAR(64) NOT NULL UNIQUE, cart_id INT UNSIGNED NULL, customer_id INT UNSIGNED NULL, email VARCHAR(190) NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '',
  status ENUM('pending','processing','completed','cancelled','expired') NOT NULL DEFAULT 'pending',
  payment_status ENUM('unpaid','failed','paid','partially_refunded','refunded') NOT NULL DEFAULT 'unpaid',
  provider VARCHAR(30) NOT NULL, is_test TINYINT NOT NULL DEFAULT 0, currency CHAR(3) NOT NULL, prices_include_tax TINYINT NOT NULL, subtotal INT UNSIGNED NOT NULL, discount INT UNSIGNED NOT NULL DEFAULT 0, shipping INT UNSIGNED NOT NULL DEFAULT 0,
  shipping_tax INT UNSIGNED NOT NULL DEFAULT 0, tax INT UNSIGNED NOT NULL DEFAULT 0, total INT UNSIGNED NOT NULL, refunded INT UNSIGNED NOT NULL DEFAULT 0, coupon_id INT UNSIGNED NULL, coupon_code VARCHAR(40) NOT NULL DEFAULT '',
  shipping_name VARCHAR(120) NOT NULL DEFAULT '', address JSON NULL, country CHAR(2) NOT NULL DEFAULT '', customer_note VARCHAR(500) NOT NULL DEFAULT '', attention VARCHAR(300) NOT NULL DEFAULT '',
  reserve_until DATETIME NULL, paid_at DATETIME NULL, created_at DATETIME NOT NULL, KEY (created_at), KEY (customer_id), KEY (email), KEY (status, reserve_until), KEY (payment_status, created_at),
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL, FOREIGN KEY (coupon_id) REFERENCES coupons(id) ON DELETE SET NULL);
CREATE TABLE order_lines (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NULL, product_id INT UNSIGNED NULL, sku VARCHAR(64) NOT NULL, title VARCHAR(190) NOT NULL, options VARCHAR(300) NOT NULL DEFAULT '',
  fulfilment ENUM('physical','digital','pod') NOT NULL, qty SMALLINT UNSIGNED NOT NULL, unit_amount INT UNSIGNED NOT NULL, discount INT UNSIGNED NOT NULL DEFAULT 0, tax_name VARCHAR(60) NOT NULL DEFAULT '', tax_bp INT UNSIGNED NOT NULL DEFAULT 0,
  tax INT UNSIGNED NOT NULL DEFAULT 0, total INT UNSIGNED NOT NULL, refunded_qty SMALLINT UNSIGNED NOT NULL DEFAULT 0, KEY (order_id), KEY (product_id), FOREIGN KEY (order_id) REFERENCES orders(id),
  FOREIGN KEY (variant_id) REFERENCES variants(id) ON DELETE SET NULL, FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL);
CREATE TABLE reservations (order_id INT UNSIGNED NOT NULL, variant_id INT UNSIGNED NOT NULL, qty INT UNSIGNED NOT NULL, state ENUM('held','consumed','released') NOT NULL DEFAULT 'held',
  PRIMARY KEY (order_id, variant_id), FOREIGN KEY (order_id) REFERENCES orders(id), FOREIGN KEY (variant_id) REFERENCES variants(id));
CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, provider VARCHAR(30) NOT NULL, session_ref VARCHAR(190) NOT NULL DEFAULT '', session_url VARCHAR(1500) NOT NULL DEFAULT '', provider_ref VARCHAR(190) NULL, amount INT UNSIGNED NOT NULL, currency CHAR(3) NOT NULL,
  status ENUM('started','succeeded','failed','duplicate','mismatch') NOT NULL DEFAULT 'started', created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY (provider, provider_ref), KEY (provider, session_ref), KEY (order_id),
  FOREIGN KEY (order_id) REFERENCES orders(id));
CREATE TABLE refunds (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, payment_id INT UNSIGNED NOT NULL, amount INT UNSIGNED NOT NULL, reason VARCHAR(300) NOT NULL DEFAULT '', idempotency_key CHAR(64) NOT NULL UNIQUE,
  provider_ref VARCHAR(190) NOT NULL DEFAULT '', status ENUM('pending','succeeded','failed') NOT NULL DEFAULT 'pending', error VARCHAR(300) NOT NULL DEFAULT '', plan JSON NOT NULL, admin_id INT UNSIGNED NULL, created_at DATETIME NOT NULL,
  KEY (order_id), KEY (created_at), FOREIGN KEY (order_id) REFERENCES orders(id), FOREIGN KEY (payment_id) REFERENCES payments(id));
CREATE TABLE fulfilments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, kind ENUM('physical','digital','pod') NOT NULL, status ENUM('to_do','packed','shipped','delivered','cancelled') NOT NULL DEFAULT 'to_do',
  carrier VARCHAR(80) NOT NULL DEFAULT '', tracking_number VARCHAR(120) NOT NULL DEFAULT '', tracking_url VARCHAR(500) NOT NULL DEFAULT '', shipped_at DATETIME NULL, updated_at DATETIME NOT NULL,
  UNIQUE KEY (order_id, kind), KEY (status), FOREIGN KEY (order_id) REFERENCES orders(id));
CREATE TABLE entitlements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_line_id INT UNSIGNED NOT NULL UNIQUE, order_id INT UNSIGNED NOT NULL, customer_id INT UNSIGNED NULL, variant_id INT UNSIGNED NOT NULL, max_downloads SMALLINT UNSIGNED NOT NULL,
  downloads SMALLINT UNSIGNED NOT NULL DEFAULT 0, revoked_at DATETIME NULL, created_at DATETIME NOT NULL, KEY (order_id), KEY (customer_id),
  FOREIGN KEY (order_line_id) REFERENCES order_lines(id), FOREIGN KEY (order_id) REFERENCES orders(id), FOREIGN KEY (variant_id) REFERENCES variants(id), FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL);
CREATE TABLE returns (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, order_id INT UNSIGNED NOT NULL, reason TEXT NOT NULL, status ENUM('requested','approved','received','closed','declined') NOT NULL DEFAULT 'requested', staff_note VARCHAR(500) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, KEY (order_id), KEY (status), FOREIGN KEY (order_id) REFERENCES orders(id));
CREATE TABLE reviews (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, product_id INT UNSIGNED NOT NULL, customer_id INT UNSIGNED NULL, name VARCHAR(120) NOT NULL, rating TINYINT UNSIGNED NOT NULL, body TEXT NOT NULL,
  verified TINYINT NOT NULL DEFAULT 0, status ENUM('pending','published','rejected') NOT NULL DEFAULT 'pending', created_at DATETIME NOT NULL, UNIQUE KEY (product_id, customer_id), KEY (status),
  FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE, FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL);
CREATE TABLE provider_events (id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, provider VARCHAR(30) NOT NULL, event_id VARCHAR(190) NOT NULL, type VARCHAR(80) NOT NULL, order_id INT UNSIGNED NULL, status ENUM('received','done','ignored','failed') NOT NULL DEFAULT 'received',
  message VARCHAR(500) NOT NULL DEFAULT '', attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1, created_at DATETIME NOT NULL, updated_at DATETIME NOT NULL, UNIQUE KEY (provider, event_id), KEY (status));
