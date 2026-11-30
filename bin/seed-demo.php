<?php

declare(strict_types=1);

use App\Support\Database;

require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$pdo = Database::createPdo((string) ($_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: ''));

$categoryRows = [
    ['name' => 'Femme', 'slug' => 'femme', 'description' => 'Silhouettes féminines et pièces de caractère.'],
    ['name' => 'Homme', 'slug' => 'homme', 'description' => 'Essentiels masculins et allure contemporaine.'],
    ['name' => 'Enfant', 'slug' => 'enfant', 'description' => 'Des pièces pensées pour les petits.'],
    ['name' => 'Accessoires', 'slug' => 'accessoires', 'description' => 'Les détails qui signent une allure.'],
];
$categoryIds = [];
foreach ($categoryRows as $row) {
    $stmt = $pdo->prepare(<<<'SQL'
        INSERT INTO categories (name, slug, description, position, is_active)
        VALUES (:name, :slug, :description, :position, TRUE)
        ON CONFLICT (slug) DO UPDATE SET name = EXCLUDED.name, description = EXCLUDED.description
        RETURNING id
    SQL);
    $stmt->execute($row + ['position' => count($categoryIds)]);
    $categoryIds[$row['slug']] = (int) $stmt->fetchColumn();
}

$products = [
    ['name'=>'Blazer femme ivoire','slug'=>'blazer-femme-ivoire','category'=>'femme','gender'=>'femme','price'=>'68.00','image'=>'/assets/images/products/blazer-femme-ivoire.webp','featured'=>true,'best'=>true,'variants'=>[['S','Ivoire','3'],['M','Ivoire','4'],['L','Ivoire','2']]],
    ['name'=>'Robe midi terracotta','slug'=>'robe-midi-terracotta','category'=>'femme','gender'=>'femme','price'=>'42.00','image'=>'/assets/images/products/robe-midi-terracotta.webp','featured'=>true,'best'=>true,'variants'=>[['S','Terracotta','4'],['M','Terracotta','5'],['L','Terracotta','3']]],
    ['name'=>'Chemise lin ivoire','slug'=>'chemise-lin-ivoire','category'=>'homme','gender'=>'homme','price'=>'35.00','image'=>'/assets/images/products/chemise-lin-ivoire.webp','featured'=>true,'best'=>false,'variants'=>[['M','Ivoire','5'],['L','Ivoire','5'],['XL','Ivoire','3']]],
    ['name'=>'Costume Gombe noir','slug'=>'costume-gombe-noir','category'=>'homme','gender'=>'homme','price'=>'120.00','image'=>'/assets/images/products/costume-gombe-noir.webp','featured'=>true,'best'=>true,'variants'=>[['48','Noir','2'],['50','Noir','3'],['52','Noir','2']]],
    ['name'=>'Pantalon chino olive','slug'=>'pantalon-chino-olive','category'=>'homme','gender'=>'homme','price'=>'39.00','image'=>'/assets/images/products/pantalon-chino-olive.webp','featured'=>false,'best'=>false,'variants'=>[['40','Olive','4'],['42','Olive','4'],['44','Olive','2']]],
    ['name'=>'Robe fille cérémonie','slug'=>'robe-fille','category'=>'enfant','gender'=>'enfant','price'=>'28.00','image'=>'/assets/images/products/robe-fille.webp','featured'=>true,'best'=>false,'variants'=>[['4 ans','Rose poudré','3'],['6 ans','Rose poudré','3'],['8 ans','Rose poudré','2']]],
    ['name'=>'Accessoires signature','slug'=>'accessoires-luxe','category'=>'accessoires','gender'=>'unisexe','price'=>'18.00','image'=>'/assets/images/products/accessoires-luxe.webp','featured'=>false,'best'=>true,'variants'=>[['Unique','Doré','8']]],
];
foreach ($products as $item) {
    $stmt = $pdo->prepare(<<<'SQL'
        INSERT INTO products (category_id, name, slug, description, material_care, gender, base_price, currency, is_featured, is_bestseller, is_active)
        VALUES (:category_id, :name, :slug, :description, :care, :gender, :price, 'USD', :featured, :best, TRUE)
        ON CONFLICT (slug) DO UPDATE SET
          category_id = EXCLUDED.category_id, name = EXCLUDED.name, description = EXCLUDED.description,
          gender = EXCLUDED.gender, base_price = EXCLUDED.base_price,
          is_featured = EXCLUDED.is_featured, is_bestseller = EXCLUDED.is_bestseller, is_active = TRUE,
          updated_at = now()
        RETURNING id
    SQL);
    $stmt->execute([
        'category_id'=>$categoryIds[$item['category']], 'name'=>$item['name'], 'slug'=>$item['slug'],
        'description'=>'Une pièce sélectionnée par NAD’STORE. Coupe soignée, style intemporel et disponibilité selon la variante choisie.',
        'care'=>'Conseil : suivre les indications d’entretien figurant sur l’étiquette.',
        'gender'=>$item['gender'], 'price'=>$item['price'], 'featured'=>$item['featured'] ? 'true' : 'false', 'best'=>$item['best'] ? 'true' : 'false',
    ]);
    $productId = (int) $stmt->fetchColumn();

    $imageCheck = $pdo->prepare('SELECT 1 FROM product_images WHERE product_id = :id AND url = :url');
    $imageCheck->execute(['id'=>$productId,'url'=>$item['image']]);
    if (!$imageCheck->fetchColumn()) {
        $pdo->prepare('INSERT INTO product_images (product_id, url, alt_text, position) VALUES (:id, :url, :alt, 0)')
            ->execute(['id'=>$productId,'url'=>$item['image'],'alt'=>$item['name']]);
    }

    foreach ($item['variants'] as $index => $variant) {
        [$size,$color,$qty] = $variant;
        $sku = strtoupper('NAD-' . substr($item['slug'],0,10) . '-' . preg_replace('/[^A-Z0-9]/','',strtoupper($size)) . '-' . ($index+1));
        $hex = match ($color) { 'Noir'=>'#171717','Ivoire'=>'#e9e2d6','Terracotta'=>'#b85d3b','Olive'=>'#68734a','Rose poudré'=>'#d9a6a8','Doré'=>'#c49a45', default=>'#999999' };
        $pdo->prepare(<<<'SQL'
            INSERT INTO product_variants (product_id, sku, size, color, color_hex, stock_qty, reserved_qty, low_stock_threshold)
            VALUES (:pid, :sku, :size, :color, :hex, :qty, 0, 2)
            ON CONFLICT (product_id, size, color) DO UPDATE SET
              sku = EXCLUDED.sku, color_hex = EXCLUDED.color_hex,
              stock_qty = GREATEST(product_variants.stock_qty, EXCLUDED.stock_qty)
        SQL)->execute(['pid'=>$productId,'sku'=>$sku,'size'=>$size,'color'=>$color,'hex'=>$hex,'qty'=>(int)$qty]);
    }
}

$zones = [
    ['Gombe','2.00'],['Lingwala','2.50'],['Barumbu','2.50'],['Kinshasa','2.50'],
    ['Kasa-Vubu','3.00'],['Ngiri-Ngiri','3.00'],['Bandalungwa','3.00'],['Kintambo','3.50'],
    ['Ngaliema','4.00'],['Limete','3.50'],['Lemba','4.00'],['Matete','4.00'],
];
foreach ($zones as [$commune,$fee]) {
    $pdo->prepare(<<<'SQL'
        INSERT INTO delivery_zones (commune, fee, estimated_hours, cod_allowed, is_active)
        VALUES (:commune, :fee, 24, TRUE, TRUE)
        ON CONFLICT (commune) DO UPDATE SET fee = EXCLUDED.fee, is_active = TRUE
    SQL)->execute(['commune'=>$commune,'fee'=>$fee]);
}
$pdo->prepare("INSERT INTO settings (key,value) VALUES ('usd_cdf_rate','2850') ON CONFLICT (key) DO NOTHING")->execute();

$hero = $pdo->prepare(<<<'SQL'
    INSERT INTO banners (title, subtitle, badge_text, cta_label, cta_url, image_url, placement, position, is_active)
    SELECT :title, :subtitle, :badge, :cta, '/catalogue', :image, 'hero', 0, TRUE
    WHERE NOT EXISTS (SELECT 1 FROM banners WHERE placement='hero' AND title=:title_check)
SQL);
$hero->execute([
    'title'=>'Le style se vit. Il ne se suit pas.',
    'subtitle'=>'Des essentiels soigneusement sélectionnés pour accompagner chaque moment de votre quotidien.',
    'badge'=>'Nouvelle collection','cta'=>'Explorer la collection',
    'image'=>'/assets/images/banners/hero-editorial-1400.webp',
    'title_check'=>'Le style se vit. Il ne se suit pas.',
]);
fwrite(STDOUT, "Catalogue de démonstration prêt : " . count($products) . " produits, " . count($zones) . " zones de livraison.\n");
fwrite(STDOUT, "Les produits et stocks de démonstration sont à remplacer/valider avant ouverture au public.\n");
