<?php

declare(strict_types=1);

use Phinx\\Migration\\AbstractMigration;

final class SeedNadstoreCatalog extends AbstractMigration
{
    public function up(): void
    {
        $this->execute(<<<'SQL'
            INSERT INTO categories (name, slug, description, position, is_active)
            VALUES ('Nouveautés', 'nouveautes', 'Sélection des nouveaux articles NAD''STORE', 5, TRUE)
            ON CONFLICT (slug) DO UPDATE SET is_active = TRUE;

            UPDATE products
            SET is_active = FALSE, updated_at = now()
            WHERE slug IN (
                'blazer-femme-ivoire', 'robe-midi-terracotta', 'chemise-lin-ivoire',
                'costume-gombe-noir', 'pantalon-chino-olive', 'robe-fille',
                'accessoires-luxe'
            );
        SQL);

        $categoryId = (int) $this->fetchRow(
            "SELECT id FROM categories WHERE slug = 'nouveautes'"
        )['id'];

        $products = [
          {
                    'name' => 'Article NAD'STORE 01',
                    'slug' => 'article-nadstore-01',
                    'file' => 'Meta_AI_AQM43ri-Ge489F-nNlyNxMj0Y0gIwGoX1cp58iLkVLHVVJD9cQrfc_5OnGGZDf2SzBlXn2ox56XsNyVF9HULc60X_20261202_095331.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 02',
                    'slug' => 'article-nadstore-02',
                    'file' => 'Meta_AI_AQML7T6Wggw7pst_x-fs2QF-2c0a-G9DUBnnCmFS8TiGwhqzoedeUqC-PsM-QiTzXKqpQa8FstuSIHy009Cv-oSw_20261202_095443.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 03',
                    'slug' => 'article-nadstore-03',
                    'file' => 'Meta_AI_AQMggawN_siAQX0qZkAtnmkiiPHgasK8b1JszjjIHf3-tx4uq0DEwL6n8lcYFbMoVf9BCGH5FaZLOXTYxCSVD7mP_20261202_095405.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 04',
                    'slug' => 'article-nadstore-04',
                    'file' => 'Meta_AI_AQMu50Pau6N6HDitpfOyIz_Qsk_ty654SPazA_Cddc7_RM1YraXpND1RFIXQnf3aLk5e-H9sRPVKpR_Vohc3nqzP_20261202_095214.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 05',
                    'slug' => 'article-nadstore-05',
                    'file' => 'Meta_AI_AQN2PEkdkxo8vT36svpHkEcJb2ls9TjPgEPIZrO_iARWwk5OArkJ2HzWz3bvFcxv8cbJuh5JGmQ7PkO61Qlwkhwz_20261202_095418.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 06',
                    'slug' => 'article-nadstore-06',
                    'file' => 'Meta_AI_AQN8ybpLzhHUw8uIid47EAxrZcMvnrCCKdnZUnysKUEQqn3hPpztt5ycGbLHUBcuVBz72j99PwC93EXB0fVvX758_20261202_095431.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 07',
                    'slug' => 'article-nadstore-07',
                    'file' => 'Meta_AI_AQNXxTAAGl-RpW7L54OSTq5Nv-0LnR6q2r_kQEQNb86HTJ5RYgAnQBv_aSswwAeZgvsNTzwlIntVSNP-DKVs4fNn_20261202_095201.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 08',
                    'slug' => 'article-nadstore-08',
                    'file' => 'Meta_AI_AQOH48dYHScfWsR1MM_2yoXpONpomTe5Cw6myNcDOSKOwNUtzsaoUytjJusL6Bya8TYE8YWNo40FBh8jIK52aw2L_20261202_095251.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 09',
                    'slug' => 'article-nadstore-09',
                    'file' => 'Meta_AI_AQOMnw6DaF0n3R2dzlenc65tniBuxe_2Q6BK1ZHdd61yBzP6OO_0oU0VbDmbRaEtE3CUCZVWG1pi5F8uiDdThF7N_20261202_095237.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 10',
                    'slug' => 'article-nadstore-10',
                    'file' => 'Meta_AI_AQP0wXK5aah3bv3vPLEdBCA72P5do0E_VMP8BqKNvAtcFq-VhFmAR1b-BsA-uwx_Yn4hZJU4tvmCIcJbnu5Iu5Xt_20261202_095353.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 11',
                    'slug' => 'article-nadstore-11',
                    'file' => 'Meta_AI_AQP1OAqlVY4buU-jRsxg3LxTMnhzwLz3peUUTZP67AX1EFMqU4UE4z6l8nU5UgzrDsI4c9_waMWM5aIOgTw2WJka_20261202_095144.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 12',
                    'slug' => 'article-nadstore-12',
                    'file' => 'Meta_AI_AQP1b9zsCJflt-isYpJf4hpFHSlfpY1pre_zjsKKsFaiWi5wJ0HWehy4RQW62B-9dG3iRG9kmRfinNujGYCbavSK_20261202_095226.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 13',
                    'slug' => 'article-nadstore-13',
                    'file' => 'Meta_AI_AQPQ4fGfqj7aYzTkhfIosN4rP1iinWKdQhXRxrt86nVHaCKW6SDeMpirHlYKqKeaU7y8TLwzQoeBdTu2ou38dQyg_20261202_094843.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 14',
                    'slug' => 'article-nadstore-14',
                    'file' => 'Meta_AI_AQPSR0LKN0tcvvhhRJIy8K03flg3U6bbB6HSc3URVgI0RSAyAbK-sBD6od9_OI7ZOhvgtpxIoLS4XMjD6zQ26dvw_20261202_095318.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 15',
                    'slug' => 'article-nadstore-15',
                    'file' => 'Meta_AI_AQPVJ8QOqXCnbZ3NmoKZ-JoEXYJo9BNp49r007qlp6k2FeyW50Y6Sgppe9Imga1jaMoBIbXDeEostjiRmPo0QrUk_20261202_094057.jpg'
          },
          {
                    'name' => 'Article NAD'STORE 16',
                    'slug' => 'article-nadstore-16',
                    'file' => 'Meta_AI_AQPx1sQBSoNCrramw3c577ahdHCRB4Etsyazdq7C5bdPKWjx02HhbLCpcsdPWXNubn3FukeBxr9oKbIq7oQvb8jw_20261202_095132.jpg'
          }
];

        foreach ($products as $product) {
            $existing = $this->fetchRow(
                "SELECT id FROM products WHERE slug = " . $this->getAdapter()->getConnection()->quote($product['slug'])
            );

            if ($existing) {
                $productId = (int) $existing['id'];
                $this->execute(
                    "UPDATE products SET category_id = {$categoryId}, name = " .
                    $this->getAdapter()->getConnection()->quote($product['name']) .
                    ", description = 'Nouvel article NAD''STORE. Prix à confirmer par le gestionnaire.', " .
                    "gender = 'unisexe', base_price = 0, currency = 'USD', is_active = TRUE, updated_at = now() " .
                    "WHERE id = {$productId}"
                );
            } else {
                $this->execute(
                    "INSERT INTO products (category_id, name, slug, description, gender, base_price, currency, is_active) VALUES (" .
                    "{$categoryId}, " .
                    $this->getAdapter()->getConnection()->quote($product['name']) . ", " .
                    $this->getAdapter()->getConnection()->quote($product['slug']) . ", " .
                    "'Nouvel article NAD''STORE. Prix à confirmer par le gestionnaire.', 'unisexe', 0, 'USD', TRUE)"
                );
                $productId = (int) $this->getAdapter()->getConnection()->lastInsertId('products_id_seq');
            }

            $imageUrl = '/assets/images/products/' . $product['file'];
            $imageExists = $this->fetchRow(
                "SELECT id FROM product_images WHERE product_id = {$productId} AND url = " .
                $this->getAdapter()->getConnection()->quote($imageUrl)
            );

            if (!$imageExists) {
                $this->execute(
                    "INSERT INTO product_images (product_id, url, alt_text, position) VALUES (" .
                    "{$productId}, " .
                    $this->getAdapter()->getConnection()->quote($imageUrl) . ", " .
                    $this->getAdapter()->getConnection()->quote($product['name']) . ", 0)"
                );
            }
        }
    }

    public function down(): void
    {
        $this->execute(<<<'SQL'
            DELETE FROM products WHERE slug LIKE 'article-nadstore-%';
            UPDATE products SET is_active = TRUE, updated_at = now()
            WHERE slug IN (
                'blazer-femme-ivoire', 'robe-midi-terracotta', 'chemise-lin-ivoire',
                'costume-gombe-noir', 'pantalon-chino-olive', 'robe-fille',
                'accessoires-luxe'
            );
            DELETE FROM categories WHERE slug = 'nouveautes';
        SQL);
    }
}
