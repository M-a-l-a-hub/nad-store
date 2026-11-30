<?php

declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class InitialSchema extends AbstractMigration
{
    public function up(): void
    {
        $this->execute('CREATE EXTENSION IF NOT EXISTS citext');
        $this->execute('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        $this->execute(<<<'SQL'
        CREATE TABLE users (
          id BIGSERIAL PRIMARY KEY,
          email CITEXT UNIQUE,
          phone VARCHAR(20) UNIQUE,
          password_hash TEXT NOT NULL,
          full_name VARCHAR(120) NOT NULL,
          role VARCHAR(20) NOT NULL DEFAULT 'customer'
            CHECK (role IN ('customer','owner','manager','packer')),
          is_active BOOLEAN NOT NULL DEFAULT TRUE,
          reset_token_hash VARCHAR(64),
          reset_expires_at TIMESTAMPTZ,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
          CHECK (email IS NOT NULL OR phone IS NOT NULL)
        );

        CREATE TABLE categories (
          id BIGSERIAL PRIMARY KEY,
          parent_id BIGINT REFERENCES categories(id) ON DELETE SET NULL,
          name VARCHAR(100) NOT NULL,
          slug VARCHAR(120) NOT NULL UNIQUE,
          description TEXT,
          image_url TEXT,
          position INT NOT NULL DEFAULT 0,
          is_active BOOLEAN NOT NULL DEFAULT TRUE
        );

        CREATE TABLE brands (
          id BIGSERIAL PRIMARY KEY,
          name VARCHAR(100) NOT NULL UNIQUE,
          slug VARCHAR(120) NOT NULL UNIQUE
        );

        CREATE TABLE products (
          id BIGSERIAL PRIMARY KEY,
          category_id BIGINT NOT NULL REFERENCES categories(id),
          brand_id BIGINT REFERENCES brands(id) ON DELETE SET NULL,
          name VARCHAR(200) NOT NULL,
          slug VARCHAR(220) NOT NULL UNIQUE,
          description TEXT,
          material_care TEXT,
          gender VARCHAR(10) CHECK (gender IN ('homme','femme','enfant','unisexe')),
          base_price NUMERIC(12,2) NOT NULL CHECK (base_price >= 0),
          compare_at_price NUMERIC(12,2) CHECK (compare_at_price >= 0),
          currency CHAR(3) NOT NULL DEFAULT 'USD',
          is_featured BOOLEAN NOT NULL DEFAULT FALSE,
          is_bestseller BOOLEAN NOT NULL DEFAULT FALSE,
          is_active BOOLEAN NOT NULL DEFAULT TRUE,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
          updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );
        CREATE INDEX idx_products_category ON products(category_id) WHERE is_active;
        CREATE INDEX idx_products_name_trgm ON products USING gin (name gin_trgm_ops);

        CREATE TABLE product_variants (
          id BIGSERIAL PRIMARY KEY,
          product_id BIGINT NOT NULL REFERENCES products(id) ON DELETE CASCADE,
          sku VARCHAR(60) NOT NULL UNIQUE,
          size VARCHAR(20) NOT NULL,
          color VARCHAR(40) NOT NULL,
          color_hex VARCHAR(16) NOT NULL DEFAULT '#111111',
          price_override NUMERIC(12,2) CHECK (price_override >= 0),
          stock_qty INT NOT NULL DEFAULT 0 CHECK (stock_qty >= 0),
          reserved_qty INT NOT NULL DEFAULT 0 CHECK (reserved_qty >= 0),
          low_stock_threshold INT NOT NULL DEFAULT 2,
          UNIQUE (product_id, size, color),
          CHECK (reserved_qty <= stock_qty)
        );

        CREATE TABLE product_images (
          id BIGSERIAL PRIMARY KEY,
          product_id BIGINT NOT NULL REFERENCES products(id) ON DELETE CASCADE,
          color VARCHAR(40),
          url TEXT NOT NULL,
          alt_text VARCHAR(200),
          position INT NOT NULL DEFAULT 0
        );

        CREATE TABLE delivery_zones (
          id BIGSERIAL PRIMARY KEY,
          commune VARCHAR(80) NOT NULL UNIQUE,
          fee NUMERIC(12,2) NOT NULL CHECK (fee >= 0),
          estimated_hours INT NOT NULL DEFAULT 24,
          cod_allowed BOOLEAN NOT NULL DEFAULT TRUE,
          cod_max_amount NUMERIC(12,2),
          is_active BOOLEAN NOT NULL DEFAULT TRUE
        );

        CREATE TABLE customer_addresses (
          id BIGSERIAL PRIMARY KEY,
          user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
          label VARCHAR(60) NOT NULL DEFAULT 'Domicile',
          zone_id BIGINT NOT NULL REFERENCES delivery_zones(id),
          address_line TEXT NOT NULL,
          phone VARCHAR(20) NOT NULL,
          is_default BOOLEAN NOT NULL DEFAULT FALSE,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE coupons (
          id BIGSERIAL PRIMARY KEY,
          code VARCHAR(40) NOT NULL UNIQUE,
          type VARCHAR(10) NOT NULL CHECK (type IN ('percent','fixed')),
          value NUMERIC(12,2) NOT NULL CHECK (value > 0),
          min_order NUMERIC(12,2) NOT NULL DEFAULT 0,
          starts_at TIMESTAMPTZ,
          ends_at TIMESTAMPTZ,
          max_uses INT,
          used_count INT NOT NULL DEFAULT 0,
          is_active BOOLEAN NOT NULL DEFAULT TRUE
        );

        CREATE TABLE orders (
          id BIGSERIAL PRIMARY KEY,
          order_number VARCHAR(20) NOT NULL UNIQUE,
          user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
          customer_name VARCHAR(120) NOT NULL,
          customer_phone VARCHAR(20) NOT NULL,
          customer_email CITEXT,
          zone_id BIGINT NOT NULL REFERENCES delivery_zones(id),
          address_line TEXT NOT NULL,
          subtotal NUMERIC(12,2) NOT NULL,
          delivery_fee NUMERIC(12,2) NOT NULL,
          discount NUMERIC(12,2) NOT NULL DEFAULT 0,
          total NUMERIC(12,2) NOT NULL,
          currency CHAR(3) NOT NULL DEFAULT 'USD',
          usd_cdf_rate NUMERIC(12,4),
          coupon_id BIGINT REFERENCES coupons(id) ON DELETE SET NULL,
          payment_method VARCHAR(20) NOT NULL
            CHECK (payment_method IN ('mpesa','airtel_money','orange_money','card','cod')),
          status VARCHAR(20) NOT NULL DEFAULT 'pending_payment'
            CHECK (status IN ('pending_payment','confirmed','preparing','shipped',
                              'delivered','cancelled','refunded')),
          notes TEXT,
          expires_at TIMESTAMPTZ,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );
        CREATE INDEX idx_orders_status_created ON orders(status, created_at DESC);
        CREATE INDEX idx_orders_user ON orders(user_id);
        CREATE INDEX idx_orders_expiry ON orders(expires_at) WHERE status = 'pending_payment';

        CREATE TABLE order_items (
          id BIGSERIAL PRIMARY KEY,
          order_id BIGINT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
          variant_id BIGINT NOT NULL REFERENCES product_variants(id),
          product_name VARCHAR(200) NOT NULL,
          sku VARCHAR(60) NOT NULL,
          size VARCHAR(20) NOT NULL,
          color VARCHAR(40) NOT NULL,
          unit_price NUMERIC(12,2) NOT NULL,
          quantity INT NOT NULL CHECK (quantity > 0)
        );

        CREATE TABLE payments (
          id BIGSERIAL PRIMARY KEY,
          order_id BIGINT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
          provider VARCHAR(30) NOT NULL,
          provider_ref VARCHAR(100) UNIQUE,
          phone VARCHAR(20),
          amount NUMERIC(12,2) NOT NULL,
          currency CHAR(3) NOT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'initiated'
            CHECK (status IN ('initiated','pending','succeeded','failed','refunded')),
          raw_payload JSONB,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
          paid_at TIMESTAMPTZ
        );

        CREATE TABLE order_status_history (
          id BIGSERIAL PRIMARY KEY,
          order_id BIGINT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
          from_status VARCHAR(20),
          to_status VARCHAR(20) NOT NULL,
          changed_by BIGINT REFERENCES users(id) ON DELETE SET NULL,
          note TEXT,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE stock_movements (
          id BIGSERIAL PRIMARY KEY,
          variant_id BIGINT NOT NULL REFERENCES product_variants(id) ON DELETE CASCADE,
          delta INT NOT NULL,
          reason VARCHAR(30) NOT NULL
            CHECK (reason IN ('purchase','sale','cancel','adjustment','return')),
          order_id BIGINT REFERENCES orders(id) ON DELETE SET NULL,
          user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
          note TEXT,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE carts (
          id BIGSERIAL PRIMARY KEY,
          token VARCHAR(64) NOT NULL UNIQUE,
          user_id BIGINT REFERENCES users(id) ON DELETE CASCADE,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
          updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE cart_items (
          id BIGSERIAL PRIMARY KEY,
          cart_id BIGINT NOT NULL REFERENCES carts(id) ON DELETE CASCADE,
          variant_id BIGINT NOT NULL REFERENCES product_variants(id) ON DELETE CASCADE,
          quantity INT NOT NULL CHECK (quantity > 0),
          UNIQUE (cart_id, variant_id)
        );

        CREATE TABLE wishlists (
          id BIGSERIAL PRIMARY KEY,
          user_id BIGINT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
          product_id BIGINT NOT NULL REFERENCES products(id) ON DELETE CASCADE,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
          UNIQUE (user_id, product_id)
        );

        CREATE TABLE reviews (
          id BIGSERIAL PRIMARY KEY,
          product_id BIGINT NOT NULL REFERENCES products(id) ON DELETE CASCADE,
          user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
          author_name VARCHAR(100) NOT NULL,
          rating INT NOT NULL CHECK (rating BETWEEN 1 AND 5),
          comment TEXT NOT NULL,
          is_approved BOOLEAN NOT NULL DEFAULT FALSE,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE banners (
          id BIGSERIAL PRIMARY KEY,
          title VARCHAR(160) NOT NULL,
          subtitle TEXT,
          badge_text VARCHAR(60),
          cta_label VARCHAR(60) NOT NULL DEFAULT 'Découvrir',
          cta_url VARCHAR(255) NOT NULL DEFAULT '/catalogue',
          image_url TEXT NOT NULL,
          placement VARCHAR(20) NOT NULL DEFAULT 'hero' CHECK (placement IN ('hero','promo')),
          position INT NOT NULL DEFAULT 0,
          starts_at TIMESTAMPTZ,
          ends_at TIMESTAMPTZ,
          is_active BOOLEAN NOT NULL DEFAULT TRUE
        );

        CREATE TABLE notifications_log (
          id BIGSERIAL PRIMARY KEY,
          order_id BIGINT REFERENCES orders(id) ON DELETE CASCADE,
          channel VARCHAR(20) NOT NULL CHECK (channel IN ('email','sms','whatsapp')),
          recipient VARCHAR(160) NOT NULL,
          subject VARCHAR(200),
          body TEXT NOT NULL,
          status VARCHAR(20) NOT NULL DEFAULT 'sent',
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE settings (
          key VARCHAR(60) PRIMARY KEY,
          value TEXT NOT NULL,
          updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );

        CREATE TABLE audit_logs (
          id BIGSERIAL PRIMARY KEY,
          user_id BIGINT REFERENCES users(id) ON DELETE SET NULL,
          action VARCHAR(60) NOT NULL,
          entity VARCHAR(40),
          entity_id BIGINT,
          details JSONB,
          ip INET,
          created_at TIMESTAMPTZ NOT NULL DEFAULT now()
        );
        SQL);
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
        DROP TABLE IF EXISTS audit_logs;
        DROP TABLE IF EXISTS settings;
        DROP TABLE IF EXISTS notifications_log;
        DROP TABLE IF EXISTS banners;
        DROP TABLE IF EXISTS reviews;
        DROP TABLE IF EXISTS wishlists;
        DROP TABLE IF EXISTS cart_items;
        DROP TABLE IF EXISTS carts;
        DROP TABLE IF EXISTS stock_movements;
        DROP TABLE IF EXISTS order_status_history;
        DROP TABLE IF EXISTS payments;
        DROP TABLE IF EXISTS order_items;
        DROP TABLE IF EXISTS orders;
        DROP TABLE IF EXISTS coupons;
        DROP TABLE IF EXISTS customer_addresses;
        DROP TABLE IF EXISTS delivery_zones;
        DROP TABLE IF EXISTS product_images;
        DROP TABLE IF EXISTS product_variants;
        DROP TABLE IF EXISTS products;
        DROP TABLE IF EXISTS brands;
        DROP TABLE IF EXISTS categories;
        DROP TABLE IF EXISTS users;
        SQL);
    }
}
