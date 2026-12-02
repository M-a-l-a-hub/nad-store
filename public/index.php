<?php

declare(strict_types=1);

use App\Domain\OrderStatus;
use App\Gateways\LogMailer;
use App\Gateways\LogSmsWhatsApp;
use App\Gateways\SandboxMobileMoneyGateway;
use App\Repositories\AuditLogRepository;
use App\Repositories\BannerRepository;
use App\Repositories\CartRepository;
use App\Repositories\CategoryRepository;
use App\Repositories\CouponRepository;
use App\Repositories\DeliveryZoneRepository;
use App\Repositories\OrderRepository;
use App\Repositories\ProductRepository;
use App\Repositories\SettingsRepository;
use App\Repositories\UserRepository;
use App\Services\AuthService;
use App\Services\CartService;
use App\Services\CatalogService;
use App\Services\NotificationService;
use App\Services\OrderService;
use App\Services\StockService;
use App\Support\Csrf;
use App\Support\Database;
use App\Support\Flash;
use App\Support\RateLimiter;
use App\Support\ViewHelpers;
use Monolog\Handler\StreamHandler;
use Monolog\Logger;
use Slim\Factory\AppFactory;
use Slim\Views\Twig;
use Slim\Views\TwigMiddleware;

require dirname(__DIR__) . '/vendor/autoload.php';

if (is_file(dirname(__DIR__) . '/.env')) {
    Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
}

date_default_timezone_set('Africa/Kinshasa');
$debug = filter_var($_ENV['APP_DEBUG'] ?? getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL);
$pdo = Database::createPdo((string) ($_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: ''));
$pdo->exec("SET TIME ZONE 'Africa/Kinshasa'");

if (session_status() !== PHP_SESSION_ACTIVE) {
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_ENV['APP_ENV'] ?? 'local') === 'production');
    session_name('nadstore_session');
    session_set_cookie_params([
        'lifetime' => 0, 'path' => '/', 'secure' => $secure,
        'httponly' => true, 'samesite' => 'Lax',
    ]);
    session_start();
}

$logPath = dirname(__DIR__) . '/' . ltrim((string) ($_ENV['LOG_PATH'] ?? 'storage/logs/app.log'), '/');
if (!is_dir(dirname($logPath))) {
    mkdir(dirname($logPath), 0775, true);
}
$logger = new Logger('nadstore');
$logger->pushHandler(new StreamHandler($logPath, Logger::INFO));

$csrf = new Csrf();
$flash = new Flash();
$settings = new SettingsRepository($pdo);
$users = new UserRepository($pdo);
$categories = new CategoryRepository($pdo);
$products = new ProductRepository($pdo);
$banners = new BannerRepository($pdo);
$zones = new DeliveryZoneRepository($pdo);
$carts = new CartRepository($pdo);
$orders = new OrderRepository($pdo);
$audit = new AuditLogRepository($pdo);
$coupons = new CouponRepository($pdo);
$cart = new CartService($carts, $settings);
$auth = new AuthService($users, $pdo);
$gateway = new SandboxMobileMoneyGateway((string) ($_ENV['PAYMENT_WEBHOOK_SECRET'] ?? getenv('PAYMENT_WEBHOOK_SECRET') ?: 'local-webhook-secret-change-me'));
$mailer = new LogMailer($pdo, $logger);
$sms = new LogSmsWhatsApp($pdo, $logger);
$notifications = new NotificationService($mailer, $sms);
$stock = new StockService($pdo, $audit);
$orderService = new OrderService($pdo, $orders, $zones, $coupons, $settings, $stock, $cart, $gateway, $notifications, $audit, $logger);
$catalogService = new CatalogService($pdo, $audit);
$rateLimiter = new RateLimiter(dirname(__DIR__) . '/storage/rate-limits');

$view = Twig::create(dirname(__DIR__) . '/templates', [
    'cache' => ($_ENV['APP_ENV'] ?? 'local') === 'production' ? dirname(__DIR__) . '/storage/twig' : false,
    'auto_reload' => $debug,
]);
$view->getEnvironment()->addExtension(new ViewHelpers($csrf));

$app = AppFactory::create();
$app->addBodyParsingMiddleware();
$app->addRoutingMiddleware();
$app->add(TwigMiddleware::create($app, $view));
$app->addErrorMiddleware($debug, true, true);

$render = static function ($response, string $template, array $data = []) use ($view, $auth, $cart, $flash, $settings) {
    $user = $auth->currentUser();
    $summary = $cart->getSummary($user ? (int) $user['id'] : null);
    return $view->render($response, $template, $data + [
        'site_name' => "NAD'STORE",
        'site_url' => rtrim((string) ($_ENV['APP_URL'] ?? ''), '/'),
        'current_user' => $user,
        'cart_count' => $summary['item_count'],
        'usd_cdf_rate' => $settings->getUsdCdfRate(),
        'whatsapp_number' => (string) ($_ENV['WHATSAPP_BUSINESS_NUMBER'] ?? getenv('WHATSAPP_BUSINESS_NUMBER') ?: ''),
        'flash_messages' => $flash->consume(),
    ]);
};
$input = static function ($request): array {
    $body = $request->getParsedBody();
    return is_array($body) ? $body : [];
};
$uploadedImage = static function ($request): ?string {
    $files = $request->getUploadedFiles();
    $file = $files['image_file'] ?? null;
    if (!$file || $file->getError() === UPLOAD_ERR_NO_FILE) return null;
    if ($file->getError() !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Le transfert de la photo a échoué. Réessayez.');
    }
    $size = $file->getSize();
    if ($size === null || $size < 1 || $size > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('La photo doit peser 2 Mo maximum.');
    }
    $stream = $file->getStream();
    if ($stream->isSeekable()) $stream->rewind();
    $contents = $stream->getContents();
    if ($contents === '' || strlen($contents) > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('La photo est vide ou trop volumineuse.');
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->buffer($contents);
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new InvalidArgumentException('Format non accepté. Choisissez une photo JPG, PNG ou WebP.');
    }
    return 'data:' . $mime . ';base64,' . base64_encode($contents);
};
$checkCsrf = static function ($request) use ($csrf): bool {
    $body = $request->getParsedBody();
    return $csrf->verify(is_array($body) ? (string) ($body['_csrf'] ?? '') : null);
};
$redirect = static function ($response, string $to, int $status = 302) {
    return $response->withHeader('Location', $to)->withStatus($status);
};
$ip = static fn ($request): ?string => $request->getServerParams()['REMOTE_ADDR'] ?? null;


$app->get('/sitemap.xml', static function ($request, $response) use ($pdo) {
    $base = rtrim((string) ($_ENV['APP_URL'] ?? $request->getUri()->getScheme() . '://' . $request->getUri()->getHost()), '/');
    $urls = [$base . '/'];
    foreach ($pdo->query("SELECT slug FROM categories WHERE is_active = TRUE ORDER BY position, name")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        $urls[] = $base . '/c/' . rawurlencode((string) $slug);
    }
    foreach ($pdo->query("SELECT slug FROM products WHERE is_active = TRUE ORDER BY updated_at DESC")->fetchAll(PDO::FETCH_COLUMN) as $slug) {
        $urls[] = $base . '/p/' . rawurlencode((string) $slug);
    }
    $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($urls as $url) {
        $xml .= '<url><loc>' . htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8') . '</loc></url>';
    }
    $xml .= '</urlset>';
    $response->getBody()->write($xml);
    return $response->withHeader('Content-Type', 'application/xml; charset=utf-8');
});

$app->get('/sante', static function ($request, $response) use ($pdo) {
    $pdo->query('SELECT 1');
    $response->getBody()->write(json_encode(['status' => 'ok', 'app' => "NAD'STORE"], JSON_THROW_ON_ERROR));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/', static function ($request, $response) use ($render, $categories, $products, $banners, $settings) {
    return $render($response, 'home.twig', [
        'categories' => $categories->getTree(),
        'hero_banners' => $banners->activeByPlacement('hero'),
        'promo_banners' => $banners->activeByPlacement('promo'),
        'featured' => $products->getHomeSections('featured', 8),
        'bestsellers' => $products->getHomeSections('bestseller', 4),
        'new_arrivals' => $products->getNewArrivals(8),
        'rate' => $settings->getUsdCdfRate(),
    ]);
});

$app->get('/catalogue', static function ($request, $response) use ($render, $products, $categories) {
    $q = $request->getQueryParams();
    $filters = [
        'q' => trim((string) ($q['q'] ?? '')),
        'gender' => (string) ($q['genre'] ?? ''),
        'brand_id' => (string) ($q['marque'] ?? ''),
        'size' => (string) ($q['taille'] ?? ''),
        'color' => (string) ($q['couleur'] ?? ''),
        'prix_min' => is_numeric($q['prix_min'] ?? null) ? (string) $q['prix_min'] : '',
        'prix_max' => is_numeric($q['prix_max'] ?? null) ? (string) $q['prix_max'] : '',
        'in_stock' => isset($q['disponible']),
        'tri' => (string) ($q['tri'] ?? 'nouveaute'),
    ];
    $result = $products->searchCatalog($filters, max(1, (int) ($q['page'] ?? 1)), 24);
    return $render($response, 'catalog.twig', [
        'catalog' => $result, 'filters' => $filters,
        'categories' => $categories->getTree(),
        'filter_options' => $products->getFilterOptions(),
        'brands' => $categories->allBrands(),
        'page_title' => $filters['q'] !== '' ? 'Résultats pour « ' . $filters['q'] . ' »' : 'La collection',
        'query_string' => http_build_query(array_filter($q, static fn ($v, $k) => $k !== 'page' && $v !== '', ARRAY_FILTER_USE_BOTH)),
    ]);
});

$app->get('/c/{slug}', static function ($request, $response, $args) use ($render, $products, $categories) {
    $category = $categories->findBySlug((string) $args['slug']);
    if (!$category) {
        return $response->withStatus(404);
    }
    $q = $request->getQueryParams();
    $filters = [
        'q' => trim((string) ($q['q'] ?? '')), 'gender' => '',
        'brand_id' => (string) ($q['marque'] ?? ''), 'size' => (string) ($q['taille'] ?? ''),
        'color' => (string) ($q['couleur'] ?? ''), 'prix_min' => (string) ($q['prix_min'] ?? ''),
        'prix_max' => (string) ($q['prix_max'] ?? ''), 'in_stock' => isset($q['disponible']),
        'tri' => (string) ($q['tri'] ?? 'nouveaute'),
        'category_ids' => $categories->getDescendantIds((int) $category['id']),
    ];
    return $render($response, 'catalog.twig', [
        'catalog' => $products->searchCatalog($filters, max(1, (int) ($q['page'] ?? 1)), 24),
        'filters' => $filters, 'categories' => $categories->getTree(),
        'filter_options' => $products->getFilterOptions(), 'brands' => $categories->allBrands(),
        'page_title' => (string) $category['name'], 'active_category' => $category,
        'query_string' => http_build_query(array_filter($q, static fn ($v, $k) => $k !== 'page' && $v !== '', ARRAY_FILTER_USE_BOTH)),
    ]);
});

$app->get('/p/{slug}', static function ($request, $response, $args) use ($render, $products, $settings) {
    $product = $products->findBySlugWithDetails((string) $args['slug']);
    if (!$product) return $response->withStatus(404);
    return $render($response, 'product.twig', ['product' => $product, 'rate' => $settings->getUsdCdfRate()]);
});

$app->get('/api/suggestions', static function ($request, $response) use ($products) {
    $q = (string) ($request->getQueryParams()['q'] ?? '');
    $response->getBody()->write(json_encode($products->suggest($q), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
});

$app->get('/panier', static function ($request, $response) use ($render, $cart, $auth) {
    $user = $auth->currentUser();
    return $render($response, 'cart.twig', ['summary' => $cart->getSummary($user ? (int) $user['id'] : null)]);
});

$app->post('/panier/ajouter', static function ($request, $response) use ($input, $checkCsrf, $cart, $auth, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    try {
        $body = $input($request);
        $user = $auth->currentUser();
        $cart->add((int) ($body['variant_id'] ?? 0), max(1, (int) ($body['quantity'] ?? 1)), $user ? (int) $user['id'] : null);
        $flash->success('Article ajouté à votre panier.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/panier');
});

$app->post('/panier/modifier', static function ($request, $response) use ($input, $checkCsrf, $cart, $auth, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $body = $input($request); $user = $auth->currentUser();
    try { $cart->updateQuantity((int) ($body['variant_id'] ?? 0), (int) ($body['quantity'] ?? 0), $user ? (int) $user['id'] : null); }
    catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/panier');
});

$app->post('/panier/supprimer', static function ($request, $response) use ($input, $checkCsrf, $cart, $auth, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $body = $input($request); $user = $auth->currentUser();
    $cart->updateQuantity((int) ($body['variant_id'] ?? 0), 0, $user ? (int) $user['id'] : null);
    return $redirect($response, '/panier');
});

$app->get('/commande', static function ($request, $response) use ($render, $cart, $auth, $zones) {
    $user = $auth->currentUser();
    $summary = $cart->getSummary($user ? (int) $user['id'] : null);
    if ($summary['items'] === []) return $response->withHeader('Location', '/panier')->withStatus(302);
    return $render($response, 'checkout.twig', [
        'summary' => $summary, 'zones' => $zones->activeZones(), 'user' => $user,
    ]);
});

$app->post('/commande', static function ($request, $response) use ($input, $checkCsrf, $orderService, $auth, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    try {
        $user = $auth->currentUser();
        $order = $orderService->placeOrder($input($request), $user ? (int) $user['id'] : null);
        $_SESSION['last_order_number'] = (string) $order['order_number'];
        return $redirect($response, '/commande/' . rawurlencode((string) $order['order_number']) . '/confirmation');
    } catch (Throwable $e) {
        $flash->error($e->getMessage());
        return $redirect($response, '/commande');
    }
});

$app->get('/commande/{number}/confirmation', static function ($request, $response, $args) use ($render, $orders, $auth) {
    $order = $orders->findByOrderNumber((string) $args['number']);
    if (!$order) return $response->withStatus(404);
    $user = $auth->currentUser();
    $isOwner = $user && (int) ($order['user_id'] ?? 0) === (int) $user['id'];
    $isGuest = isset($_SESSION['last_order_number']) && hash_equals((string) $_SESSION['last_order_number'], (string) $order['order_number']);
    if (!$isOwner && !$isGuest) return $response->withStatus(403);
    return $render($response, 'order-success.twig', ['order' => $order]);
});


$app->post('/webhooks/paiement/{provider}', static function ($request, $response) use ($gateway, $orderService, $logger) {
    try {
        $event = $gateway->parseWebhook($request);
        $orderService->handlePaymentWebhook($event);
        $response->getBody()->write(json_encode(['received' => true], JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json');
    } catch (Throwable $e) {
        $logger->warning('Webhook paiement rejeté', ['error' => $e->getMessage()]);
        $response->getBody()->write(json_encode(['received' => false], JSON_THROW_ON_ERROR));
        return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
    }
});

$app->get('/api/commande/{number}/statut', static function ($request, $response, $args) use ($orders, $auth) {
    $order = $orders->findByOrderNumber((string) $args['number']);
    if (!$order) return $response->withStatus(404);
    $user = $auth->currentUser();
    $owner = $user && (int) ($order['user_id'] ?? 0) === (int) $user['id'];
    $guest = isset($_SESSION['last_order_number']) && hash_equals((string) $_SESSION['last_order_number'], (string) $order['order_number']);
    if (!$owner && !$guest) return $response->withStatus(403);
    $response->getBody()->write(json_encode([
        'order_number' => $order['order_number'],
        'status' => $order['status'],
        'payment_status' => $order['payment']['status'] ?? null,
    ], JSON_THROW_ON_ERROR));
    return $response->withHeader('Content-Type', 'application/json');
});

$app->get('/suivi', static function ($request, $response) use ($render) {
    return $render($response, 'tracking.twig', ['order' => null, 'searched' => false]);
});
$app->post('/suivi', static function ($request, $response) use ($input, $checkCsrf, $orders, $render, $rateLimiter, $ip, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $body = $input($request);
    if (!$rateLimiter->allow('order_tracking', $ip($request) ?? 'unknown', 12, 900)) {
        $flash->error('Trop de recherches. Réessayez dans quelques minutes.');
        return $redirect($response, '/suivi');
    }
    $order = $orders->findForTracking((string) ($body['order_number'] ?? ''), (string) ($body['phone'] ?? ''));
    return $render($response, 'tracking.twig', ['order' => $order, 'searched' => true]);
});

$app->get('/inscription', static function ($request, $response) use ($render) {
    return $render($response, 'auth-register.twig', []);
});
$app->post('/inscription', static function ($request, $response) use ($input, $checkCsrf, $auth, $flash, $redirect, $rateLimiter, $ip) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $body = $input($request);
    $clientIp = $ip($request) ?? 'unknown';
    if (!$rateLimiter->allow('registration', $clientIp, 5, 3600)) {
        $flash->error('Trop de créations de compte depuis cette connexion. Réessayez plus tard.');
        return $redirect($response, '/inscription');
    }
    try {
        if (($body['password'] ?? '') !== ($body['password_confirm'] ?? '')) {
            throw new InvalidArgumentException('Les deux mots de passe ne correspondent pas.');
        }
        $user = $auth->register(
            (string) ($body['full_name'] ?? ''),
            !empty($body['email']) ? (string) $body['email'] : null,
            !empty($body['phone']) ? (string) $body['phone'] : null,
            (string) ($body['password'] ?? '')
        );
        $flash->success('Votre compte a été créé. Bienvenue chez NAD’STORE.');
        return $redirect($response, '/compte');
    } catch (Throwable $e) {
        $flash->error($e->getMessage());
        return $redirect($response, '/inscription');
    }
});
$app->get('/connexion', static function ($request, $response) use ($render) {
    return $render($response, 'auth.twig', ['mode' => 'login']);
});
$app->post('/connexion', static function ($request, $response) use ($input, $checkCsrf, $auth, $rateLimiter, $flash, $redirect, $ip) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $body = $input($request); $addr = $ip($request) ?? 'unknown';
    if (!$rateLimiter->allow('login', $addr, 8, 900)) {
        $flash->error('Trop de tentatives. Réessayez dans 15 minutes.');
        return $redirect($response, '/connexion');
    }
    $user = $auth->attemptLogin((string) ($body['identifier'] ?? ''), (string) ($body['password'] ?? ''));
    if (!$user) {
        $flash->error('Identifiants incorrects.');
        return $redirect($response, '/connexion');
    }
    return $redirect($response, in_array($user['role'], ['owner','manager','packer'], true) ? '/admin' : '/compte');
});
$app->post('/deconnexion', static function ($request, $response) use ($checkCsrf, $auth, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $auth->logout();
    return $redirect($response, '/');
});
$app->get('/compte', static function ($request, $response) use ($render, $auth, $orders, $users, $zones) {
    $user = $auth->currentUser();
    if (!$user) return $response->withHeader('Location', '/connexion')->withStatus(302);
    return $render($response, 'account.twig', [
        'orders' => $orders->findByUser((int) $user['id']),
        'addresses' => $users->getAddresses((int) $user['id']),
        'zones' => $zones->activeZones(),
    ]);
});


$app->post('/compte/adresses', static function ($request, $response) use ($input, $checkCsrf, $auth, $users, $zones, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user) return $response->withStatus(403);
    $body = $input($request);
    try {
        $zoneId = (int) ($body['zone_id'] ?? 0);
        if (!$zones->findActive($zoneId) || trim((string) ($body['address_line'] ?? '')) === '' || trim((string) ($body['phone'] ?? '')) === '') {
            throw new InvalidArgumentException('Veuillez compléter les informations de livraison.');
        }
        $users->addAddress((int) $user['id'], [
            'label' => (string) ($body['label'] ?? 'Domicile'),
            'zone_id' => $zoneId,
            'address_line' => (string) $body['address_line'],
            'phone' => (string) $body['phone'],
            'is_default' => !empty($body['is_default']),
        ]);
        $flash->success('Adresse enregistrée.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/compte');
});
$app->post('/compte/adresses/{id}/supprimer', static function ($request, $response, $args) use ($checkCsrf, $auth, $users, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user) return $response->withStatus(403);
    $users->deleteAddress((int) $user['id'], (int) $args['id']);
    return $redirect($response, '/compte');
});

$app->get('/admin/', static function ($request, $response) {
    return $response->withHeader('Location', '/admin')->withStatus(301);
});

$app->get('/admin', static function ($request, $response) use ($render, $auth, $orders) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager','packer'], true)) return $response->withHeader('Location', '/connexion')->withStatus(302);
    if ($user['role'] === 'packer') return $response->withHeader('Location', '/admin/commandes')->withStatus(302);
    return $render($response, 'admin/dashboard.twig', ['stats' => $orders->getDashboardStats()]);
});
$app->get('/admin/commandes', static function ($request, $response) use ($render, $auth, $orders) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager','packer'], true)) return $response->withHeader('Location', '/connexion')->withStatus(302);
    return $render($response, 'admin/orders.twig', [
        'orders' => $orders->listForAdmin($request->getQueryParams()),
        'statuses' => OrderStatus::cases(),
        'filters' => $request->getQueryParams(),
    ]);
});
$app->post('/admin/commandes/{id}/statut', static function ($request, $response, $args) use ($input, $checkCsrf, $auth, $orderService, $flash, $redirect, $ip) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager','packer'], true)) return $response->withStatus(403);
    $body = $input($request);
    try {
        $status = OrderStatus::tryFrom((string) ($body['status'] ?? ''));
        if (!$status) throw new InvalidArgumentException('Statut invalide.');
        $orderService->transitionStatus((int) $args['id'], $status, (int) $user['id'], (string) ($body['note'] ?? ''), $ip($request));
        $flash->success('Statut de commande mis à jour.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/commandes');
});



$app->get('/admin/clients', static function ($request, $response) use ($render, $auth, $users) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $q = (string) ($request->getQueryParams()['q'] ?? '');
    return $render($response, 'admin/customers.twig', [
        'customers' => $users->listCustomersForAdmin($q),
        'search' => $q,
    ]);
});
$app->get('/admin/export/commandes.csv', static function ($request, $response) use ($auth, $orders) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $stream = fopen('php://temp', 'r+');
    $csvSafe = static function ($value): string {
        $text = (string) $value;
        return preg_match('/^[\\s]*[=+@-]/', $text) ? "'" . $text : $text;
    };
    fputcsv($stream, ['Commande','Date','Client','Téléphone','Commune','Sous-total USD','Livraison USD','Remise USD','Total USD','Paiement','Statut'], ';');
    foreach ($orders->listForAdmin() as $o) {
        $row = [$o['order_number'],$o['created_at'],$o['customer_name'],$o['customer_phone'],$o['commune'],$o['subtotal'],$o['delivery_fee'],$o['discount'],$o['total'],$o['payment_method'],$o['status']];
        fputcsv($stream, array_map($csvSafe, $row), ';');
    }
    rewind($stream);
    $csv = stream_get_contents($stream);
    fclose($stream);
    $response->getBody()->write("\xEF\xBB\xBF" . $csv);
    return $response->withHeader('Content-Type', 'text/csv; charset=utf-8')
        ->withHeader('Content-Disposition', 'attachment; filename="nadstore-commandes.csv"');
});
$app->get('/admin/commandes/{id}/bon.pdf', static function ($request, $response, $args) use ($auth, $orders) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager','packer'], true)) return $response->withStatus(403);
    $order = $orders->findById((int) $args['id']);
    if (!$order) return $response->withStatus(404);
    $pdf = (new App\Support\DeliverySlipPdf())->render($order, $order['items']);
    $response->getBody()->write($pdf);
    return $response->withHeader('Content-Type', 'application/pdf')
        ->withHeader('Content-Disposition', 'attachment; filename="' . $order['order_number'] . '-bon.pdf"');
});


$app->get('/admin/categories', static function ($request, $response) use ($render, $auth, $categories) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    return $render($response, 'admin/categories.twig', ['categories' => $categories->allForAdmin()]);
});
$app->post('/admin/categories', static function ($request, $response) use ($input, $checkCsrf, $auth, $categories, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $body = $input($request);
    try {
        $name = trim((string) ($body['name'] ?? ''));
        if ($name === '') throw new InvalidArgumentException('Le nom de la catégorie est obligatoire.');
        $categories->create([
            'name' => $name, 'slug' => App\Support\Slugger::slugify($name),
            'parent_id' => (int) ($body['parent_id'] ?? 0),
            'position' => (int) ($body['position'] ?? 0),
            'description' => '',
            'is_active' => true,
        ]);
        $flash->success('Catégorie créée.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/categories');
});
$app->post('/admin/categories/{id}/toggle', static function ($request, $response, $args) use ($checkCsrf, $auth, $categories, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $categories->toggleActive((int) $args['id']);
    return $redirect($response, '/admin/categories');
});
$app->get('/admin/promotions', static function ($request, $response) use ($render, $auth, $coupons) {
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    return $render($response, 'admin/coupons.twig', ['coupons' => $coupons->all()]);
});
$app->post('/admin/promotions', static function ($request, $response) use ($input, $checkCsrf, $auth, $coupons, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    $body = $input($request);
    try {
        $type = (string) ($body['type'] ?? '');
        $value = (string) ($body['value'] ?? '');
        if (!in_array($type, ['percent','fixed'], true) || !preg_match('/^\d+(\.\d{1,2})?$/', $value) || (float) $value <= 0 || ($type === 'percent' && (float) $value > 100)) {
            throw new InvalidArgumentException('Les paramètres du code promo sont invalides.');
        }
        $coupons->create([
            'code' => (string) ($body['code'] ?? ''), 'type' => $type, 'value' => $value,
            'min_order' => (string) ($body['min_order'] ?? '0'),
            'starts_at' => '', 'ends_at' => '', 'max_uses' => $body['max_uses'] ?? '',
            'is_active' => true,
        ]);
        $flash->success('Code promotionnel créé.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/promotions');
});
$app->get('/admin/bannieres', static function ($request, $response) use ($render, $auth, $banners) {
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    return $render($response, 'admin/banners.twig', ['banners' => $banners->all()]);
});
$app->post('/admin/bannieres', static function ($request, $response) use ($input, $checkCsrf, $auth, $banners, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    $body = $input($request);
    try {
        $image = $uploadedImage($request) ?? trim((string) ($body['image_url'] ?? ''));
        if ($image === '' || !str_starts_with($image, '/assets/images/') || str_contains($image, '..')) {
            throw new InvalidArgumentException('Utilisez une image déjà présente dans /assets/images/.');
        }
        $placement = in_array(($body['placement'] ?? ''), ['hero','promo'], true) ? $body['placement'] : 'hero';
        $banners->create([
            'title' => trim((string) ($body['title'] ?? '')),
            'subtitle' => (string) ($body['subtitle'] ?? ''),
            'badge_text' => (string) ($body['badge_text'] ?? ''),
            'cta_label' => (string) ($body['cta_label'] ?? 'Découvrir'),
            'cta_url' => (string) ($body['cta_url'] ?? '/catalogue'),
            'image_url' => $image, 'placement' => $placement, 'position' => 0,
            'starts_at' => '', 'ends_at' => '', 'is_active' => true,
        ]);
        $flash->success('Bannière créée.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/bannieres');
});

$app->post('/admin/promotions/{id}/toggle', static function ($request, $response, $args) use ($checkCsrf, $auth, $coupons, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    $coupons->toggleActive((int) $args['id']);
    return $redirect($response, '/admin/promotions');
});
$app->post('/admin/bannieres/{id}/toggle', static function ($request, $response, $args) use ($checkCsrf, $auth, $banners, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    $banners->toggleActive((int) $args['id']);
    return $redirect($response, '/admin/bannieres');
});

$app->get('/admin/parametres', static function ($request, $response) use ($render, $auth, $settings) {
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    return $render($response, 'admin/settings.twig', ['rate' => $settings->getUsdCdfRate()]);
});
$app->post('/admin/parametres', static function ($request, $response) use ($input, $checkCsrf, $auth, $settings, $audit, $flash, $redirect, $ip) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    $body = $input($request);
    $rate = (int) ($body['usd_cdf_rate'] ?? 0);
    if ($rate < 1 || $rate > 1000000) $flash->error('Taux de change invalide.');
    else {
        $settings->set('usd_cdf_rate', (string) $rate);
        $audit->record((int) $user['id'], 'exchange_rate_updated', 'settings', null, ['usd_cdf_rate' => $rate], $ip($request));
        $flash->success('Taux de change mis à jour.');
    }
    return $redirect($response, '/admin/parametres');
});

$app->get('/admin/produits', static function ($request, $response) use ($render, $auth, $products, $categories) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    return $render($response, 'admin/products.twig', [
        'products' => $products->listAllForAdmin(),
        'categories' => $categories->allForAdmin(),
    ]);
});
$app->post('/admin/produits', static function ($request, $response) use ($input, $uploadedImage, $checkCsrf, $auth, $catalogService, $flash, $redirect, $ip) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $body = $input($request);
    try {
        $name = trim((string) ($body['name'] ?? ''));
        $price = (string) ($body['base_price'] ?? '');
        $sku = trim((string) ($body['sku'] ?? ''));
        $size = trim((string) ($body['size'] ?? ''));
        $color = trim((string) ($body['color'] ?? ''));
        $image = trim((string) ($body['image_url'] ?? ''));
        if ($name === '' || (int) ($body['category_id'] ?? 0) < 1
            || !preg_match('/^\d+(\.\d{1,2})?$/', $price) || (float) $price <= 0
            || $sku === '' || $size === '' || $color === '') {
            throw new InvalidArgumentException('Nom, catégorie, prix et première variante sont obligatoires.');
        }
        if ($image !== '' && !str_starts_with($image, '/assets/images/') && !preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#', $image)) {
            throw new InvalidArgumentException('Choisissez une photo JPG, PNG ou WebP valide.');
        }
        $productId = $catalogService->createProduct([
            'name' => $name, 'category_id' => (int) ($body['category_id'] ?? 0),
            'description' => (string) ($body['description'] ?? ''),
            'gender' => (string) ($body['gender'] ?? 'unisexe'),
            'base_price' => $price, 'is_featured' => !empty($body['is_featured']),
            'is_bestseller' => false, 'is_active' => true,
        ], (int) $user['id'], $ip($request));
        $catalogService->addVariant($productId, [
            'sku' => $sku, 'size' => $size,
            'color' => $color, 'color_hex' => '#8b8176',
            'stock_qty' => (int) ($body['stock_qty'] ?? 0), 'low_stock_threshold' => 2,
        ]);
        if ($image !== '') {
            $catalogService->addImage($productId, $image, null, $name);
        }
        $flash->success('Produit créé. Vous pouvez ajouter d’autres variantes depuis la fiche de gestion.');
    } catch (Throwable $e) {
        $flash->error($e->getMessage());
    }
    return $redirect($response, '/admin/produits');
});


$app->post('/admin/produits/{id}/variantes', static function ($request, $response, $args) use ($input, $checkCsrf, $auth, $catalogService, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $body = $input($request);
    try {
        $catalogService->addVariant((int) $args['id'], [
            'sku' => (string) ($body['sku'] ?? ''),
            'size' => (string) ($body['size'] ?? ''),
            'color' => (string) ($body['color'] ?? ''),
            'color_hex' => (string) ($body['color_hex'] ?? '#111111'),
            'stock_qty' => (int) ($body['stock_qty'] ?? 0),
            'low_stock_threshold' => (int) ($body['low_stock_threshold'] ?? 2),
        ]);
        $flash->success('Variante ajoutée.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/produits');
});
$app->post('/admin/produits/{id}/images', static function ($request, $response, $args) use ($input, $uploadedImage, $checkCsrf, $auth, $catalogService, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $body = $input($request);
    try {
        $image = $uploadedImage($request) ?? trim((string) ($body['image_url'] ?? ''));
        if ($image === '' || (!str_starts_with($image, '/assets/images/') && !preg_match('#^data:image/(jpeg|png|webp);base64,[A-Za-z0-9+/=]+$#', $image))) {
            throw new InvalidArgumentException('Choisissez une photo JPG, PNG ou WebP valide.');
        }
        $catalogService->addImage((int) $args['id'], $image, (string) ($body['color'] ?? ''), null);
        $flash->success('Image ajoutée.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/produits');
});

$app->get('/admin/stock', static function ($request, $response) use ($render, $auth, $stock) {
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    return $render($response, 'admin/stock.twig', ['variants' => $stock->listVariantsWithAlerts()]);
});
$app->post('/admin/stock/{variant}/ajuster', static function ($request, $response, $args) use ($input, $checkCsrf, $auth, $stock, $flash, $redirect, $ip) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || !in_array($user['role'], ['owner','manager'], true)) return $response->withStatus(403);
    $body = $input($request);
    try {
        $delta = (int) ($body['delta'] ?? 0);
        if ($delta === 0) throw new InvalidArgumentException('L’ajustement doit être différent de zéro.');
        $stock->adjustStock((int) $args['variant'], $delta, 'adjustment', (int) $user['id'], (string) ($body['note'] ?? ''), $ip($request));
        $flash->success('Stock ajusté avec succès.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/stock');
});
$app->get('/admin/livraison', static function ($request, $response) use ($render, $auth, $zones) {
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    return $render($response, 'admin/zones.twig', ['zones' => $zones->allZones()]);
});
$app->post('/admin/livraison', static function ($request, $response) use ($input, $checkCsrf, $auth, $zones, $flash, $redirect) {
    if (!$checkCsrf($request)) return $response->withStatus(403);
    $user = $auth->currentUser();
    if (!$user || $user['role'] !== 'owner') return $response->withStatus(403);
    $body = $input($request);
    try {
        $commune = trim((string) ($body['commune'] ?? ''));
        $fee = (string) ($body['fee'] ?? '');
        if ($commune === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $fee)) throw new InvalidArgumentException('Commune ou tarif invalide.');
        $existingId = null;
        foreach ($zones->allZones() as $existingZone) {
            if (mb_strtolower((string) $existingZone['commune']) === mb_strtolower($commune)) {
                $existingId = (int) $existingZone['id'];
                break;
            }
        }
        $zones->upsert([
            'id' => $existingId,
            'commune' => $commune, 'fee' => $fee,
            'estimated_hours' => (int) ($body['estimated_hours'] ?? 24),
            'cod_allowed' => !empty($body['cod_allowed']),
            'cod_max_amount' => '',
            'is_active' => true,
        ]);
        $flash->success('Zone de livraison enregistrée.');
    } catch (Throwable $e) { $flash->error($e->getMessage()); }
    return $redirect($response, '/admin/livraison');
});

$app->get('/a-propos', static fn ($request, $response) => $response->withHeader('Location', '/pages/a-propos')->withStatus(302));
$app->get('/pages/{slug}', static function ($request, $response, $args) use ($render) {
    $pages = [
        'a-propos' => ['À propos de NAD’STORE', 'Une sélection de pièces choisies avec soin, au cœur de Kinshasa. Notre ambition : rendre le style accessible, avec une expérience d’achat simple, claire et fiable.'],
        'livraison-retours' => ['Livraison & retours', 'Nous livrons dans les communes de Kinshasa couvertes par notre service. Le délai indicatif est de 24 à 48 heures après confirmation. Pour une demande de retour, contactez notre équipe dans les 7 jours suivant la réception.'],
        'confidentialite' => ['Confidentialité', 'Vos informations sont utilisées uniquement pour traiter vos commandes, organiser la livraison et assurer le service client. Nous ne stockons aucune donnée de carte bancaire. Vous pouvez demander l’accès ou la suppression de vos données via notre contact.'],
        'cgv' => ['Conditions générales de vente', 'Les commandes sont confirmées après validation du paiement ou confirmation téléphonique pour le paiement à la livraison. Les prix sont affichés en USD ; l’équivalent CDF est indicatif et dépend du taux publié par la boutique.'],
        'contact' => ['Contact', 'Notre équipe est à votre écoute pour vous conseiller sur les tailles, les disponibilités et les livraisons à Kinshasa. Écrivez-nous sur WhatsApp pour une réponse rapide.'],
        'faq' => ['Questions fréquentes', 'Choisissez une taille et une couleur disponibles, ajoutez au panier puis indiquez votre commune et votre adresse. Vous pouvez payer par Mobile Money (mode sandbox tant que le compte marchand n’est pas configuré) ou à la livraison si votre zone l’autorise.'],
    ];
    $page = $pages[(string) $args['slug']] ?? null;
    if (!$page) return $response->withStatus(404);
    return $render($response, 'static.twig', ['title' => $page[0], 'content' => $page[1]]);
});

$app->run();
