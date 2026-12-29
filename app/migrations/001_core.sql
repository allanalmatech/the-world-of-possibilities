-- Core: accounts, settings, media, documents (pages, regions, menus, theme, articles)
CREATE TABLE settings (k VARCHAR(80) PRIMARY KEY, v LONGTEXT NOT NULL, updated_at DATETIME NOT NULL);
CREATE TABLE secrets (k VARCHAR(80) PRIMARY KEY, v TEXT NOT NULL, hint VARCHAR(20) NOT NULL DEFAULT '', updated_at DATETIME NOT NULL);
CREATE TABLE ui_strings (k VARCHAR(80) PRIMARY KEY, v TEXT NOT NULL);
CREATE TABLE admins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL, role ENUM('owner','editor','store') NOT NULL, status ENUM('active','disabled') NOT NULL DEFAULT 'active',
  session_epoch INT UNSIGNED NOT NULL DEFAULT 1, last_login_at DATETIME NULL, created_at DATETIME NOT NULL);
CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, phone VARCHAR(40) NOT NULL DEFAULT '',
  password_hash VARCHAR(255) NOT NULL, status ENUM('active','disabled','erased') NOT NULL DEFAULT 'active',
  email_verified_at DATETIME NULL, session_epoch INT UNSIGNED NOT NULL DEFAULT 1, last_login_at DATETIME NULL, created_at DATETIME NOT NULL);
CREATE TABLE addresses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, customer_id INT UNSIGNED NOT NULL, name VARCHAR(120) NOT NULL, phone VARCHAR(40) NOT NULL DEFAULT '',
  line1 VARCHAR(190) NOT NULL, line2 VARCHAR(190) NOT NULL DEFAULT '', city VARCHAR(120) NOT NULL, region VARCHAR(120) NOT NULL DEFAULT '',
  postcode VARCHAR(30) NOT NULL DEFAULT '', country CHAR(2) NOT NULL, created_at DATETIME NOT NULL,
  FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE);
CREATE TABLE auth_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind VARCHAR(30) NOT NULL, subject_id INT UNSIGNED NOT NULL, token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL, used_at DATETIME NULL, created_at DATETIME NOT NULL, KEY (kind, subject_id));
CREATE TABLE rate_limits (k CHAR(64) PRIMARY KEY, window_start INT UNSIGNED NOT NULL, hits INT UNSIGNED NOT NULL);
CREATE TABLE audit_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, admin_id INT UNSIGNED NULL, action VARCHAR(60) NOT NULL, entity VARCHAR(40) NOT NULL DEFAULT '',
  entity_id VARCHAR(40) NOT NULL DEFAULT '', detail TEXT NOT NULL, created_at DATETIME NOT NULL, KEY (created_at), KEY (entity, entity_id));
CREATE TABLE media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, file VARCHAR(120) NOT NULL UNIQUE, original_name VARCHAR(190) NOT NULL, mime VARCHAR(60) NOT NULL,
  width INT UNSIGNED NOT NULL, height INT UNSIGNED NOT NULL, bytes INT UNSIGNED NOT NULL, sizes JSON NOT NULL, alt VARCHAR(300) NOT NULL DEFAULT '',
  credit VARCHAR(300) NOT NULL DEFAULT '', is_sample TINYINT NOT NULL DEFAULT 0, archived_at DATETIME NULL, created_at DATETIME NOT NULL, KEY (created_at));
CREATE TABLE media_usage (media_id INT UNSIGNED NOT NULL, entity VARCHAR(30) NOT NULL, entity_id INT UNSIGNED NOT NULL, state VARCHAR(12) NOT NULL DEFAULT 'live',
  PRIMARY KEY (media_id, entity, entity_id, state), KEY (entity, entity_id), FOREIGN KEY (media_id) REFERENCES media(id));
CREATE TABLE documents (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind ENUM('page','region','block','menu','theme','article') NOT NULL, slug VARCHAR(120) NOT NULL,
  title VARCHAR(190) NOT NULL, status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft', parent_id INT UNSIGNED NULL,
  draft JSON NOT NULL, draft_version INT UNSIGNED NOT NULL DEFAULT 1, has_changes TINYINT NOT NULL DEFAULT 1, published_revision_id INT UNSIGNED NULL,
  is_sample TINYINT NOT NULL DEFAULT 0, updated_by INT UNSIGNED NULL, updated_at DATETIME NOT NULL, created_at DATETIME NOT NULL, published_at DATETIME NULL,
  UNIQUE KEY kind_slug (kind, slug), KEY (kind, status), FOREIGN KEY (parent_id) REFERENCES documents(id) ON DELETE SET NULL);
CREATE TABLE revisions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, document_id INT UNSIGNED NOT NULL, schema_version SMALLINT UNSIGNED NOT NULL DEFAULT 1, content JSON NOT NULL,
  note VARCHAR(190) NOT NULL DEFAULT '', admin_id INT UNSIGNED NULL, created_at DATETIME NOT NULL, KEY (document_id, id),
  FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE);
ALTER TABLE documents ADD FOREIGN KEY (published_revision_id) REFERENCES revisions(id) ON DELETE SET NULL;
CREATE TABLE redirects (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, from_path VARCHAR(190) NOT NULL UNIQUE, to_url VARCHAR(500) NOT NULL, code SMALLINT NOT NULL DEFAULT 301,
  hits INT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL);
CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, kind ENUM('book','merch','digital','article','video') NOT NULL, slug VARCHAR(120) NOT NULL, name VARCHAR(120) NOT NULL,
  description TEXT NOT NULL, sort INT NOT NULL DEFAULT 0, UNIQUE KEY (kind, slug));
CREATE TABLE articles (
  document_id INT UNSIGNED PRIMARY KEY, category_id INT UNSIGNED NULL, excerpt TEXT NOT NULL, search_text MEDIUMTEXT NOT NULL, cover_id INT UNSIGNED NULL,
  author VARCHAR(120) NOT NULL DEFAULT '', featured TINYINT NOT NULL DEFAULT 0, published_on DATETIME NOT NULL, KEY (published_on), KEY (category_id),
  FOREIGN KEY (document_id) REFERENCES documents(id) ON DELETE CASCADE, FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL,
  FOREIGN KEY (cover_id) REFERENCES media(id));
CREATE TABLE playlists (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, youtube_id VARCHAR(64) NULL UNIQUE, title VARCHAR(190) NOT NULL, sort INT NOT NULL DEFAULT 0);
CREATE TABLE videos (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, youtube_id VARCHAR(20) NOT NULL UNIQUE, title VARCHAR(190) NOT NULL, title_remote VARCHAR(190) NOT NULL DEFAULT '',
  description TEXT NOT NULL, description_remote TEXT NOT NULL, duration INT UNSIGNED NOT NULL DEFAULT 0, cover_id INT UNSIGNED NULL, category_id INT UNSIGNED NULL,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft', remote_state ENUM('unknown','ok','unavailable','no_embed') NOT NULL DEFAULT 'unknown',
  featured TINYINT NOT NULL DEFAULT 0, published_on DATETIME NOT NULL, synced_at DATETIME NULL, created_at DATETIME NOT NULL, KEY (status, published_on),
  FOREIGN KEY (cover_id) REFERENCES media(id), FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL);
CREATE TABLE playlist_videos (playlist_id INT UNSIGNED NOT NULL, video_id INT UNSIGNED NOT NULL, sort INT NOT NULL DEFAULT 0, PRIMARY KEY (playlist_id, video_id),
  FOREIGN KEY (playlist_id) REFERENCES playlists(id) ON DELETE CASCADE, FOREIGN KEY (video_id) REFERENCES videos(id) ON DELETE CASCADE);
CREATE TABLE testimonials (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, role VARCHAR(120) NOT NULL DEFAULT '', quote TEXT NOT NULL,
  status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft', is_sample TINYINT NOT NULL DEFAULT 0, sort INT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL);
CREATE TABLE subscribers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, email VARCHAR(190) NOT NULL UNIQUE, status ENUM('pending','active','unsubscribed') NOT NULL DEFAULT 'pending',
  consent_text VARCHAR(500) NOT NULL, consent_at DATETIME NOT NULL, confirmed_at DATETIME NULL, unsubscribed_at DATETIME NULL, source VARCHAR(60) NOT NULL DEFAULT '');
CREATE TABLE contact_messages (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL, subject VARCHAR(190) NOT NULL DEFAULT '',
  body TEXT NOT NULL, handled TINYINT NOT NULL DEFAULT 0, created_at DATETIME NOT NULL);
CREATE TABLE email_templates (k VARCHAR(60) PRIMARY KEY, name VARCHAR(120) NOT NULL, subject VARCHAR(190) NOT NULL, body TEXT NOT NULL, placeholders VARCHAR(300) NOT NULL DEFAULT '');
CREATE TABLE emails (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, to_email VARCHAR(190) NOT NULL, subject VARCHAR(190) NOT NULL, body MEDIUMTEXT NOT NULL, template VARCHAR(60) NOT NULL,
  dedupe_key VARCHAR(120) NULL UNIQUE, status ENUM('queued','sending','sent','failed') NOT NULL DEFAULT 'queued', attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  next_at DATETIME NOT NULL, error VARCHAR(300) NOT NULL DEFAULT '', sent_at DATETIME NULL, created_at DATETIME NOT NULL, KEY (status, next_at));
CREATE TABLE jobs (name VARCHAR(40) PRIMARY KEY, locked_until DATETIME NULL, last_run DATETIME NULL, last_ok TINYINT NOT NULL DEFAULT 1, last_message VARCHAR(500) NOT NULL DEFAULT '');
