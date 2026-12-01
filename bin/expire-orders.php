<?php

declare(strict_types=1);

use App\Gateways\LogMailer;
use App\Gateways\LogSmsWhatsApp;
use App\Gateways\SandboxMobileMoneyGateway;
use App\Repositories\AuditLogRepository;
use App\Repositories\CartRepository;
use App\Repositories\CouponRepository;
use App\Repositories\DeliveryZoneRepository;
use App\Repositories\OrderRepository;
use App\Repositories\SettingsRepository;
use App\Services\CartService;
use App\Services\NotificationService;
use App\Services\OrderService;
use App\Services\StockService;
use App\Support\Database;

require dirname(__DIR__) . '/vendor/autoload.php';
if (is_file(dirname(__DIR__) . '/.env')) Dotenv\Dotenv::createImmutable(dirname(__DIR__))->safeLoad();
date_default_timezone_set('Africa/Kinshasa');
$pdo = Database::createPdo((string) ($_ENV['DATABASE_URL'] ?? getenv('DATABASE_URL') ?: ''));
$logger = new Monolog\Logger('nadstore-cron');
$logger->pushHandler(new Monolog\Handler\StreamHandler('php://stderr', Monolog\Logger::INFO));
$audit = new AuditLogRepository($pdo);
$settings = new SettingsRepository($pdo);
$cart = new CartService(new CartRepository($pdo), $settings);
$notifications = new NotificationService(new LogMailer($pdo, $logger), new LogSmsWhatsApp($pdo, $logger));
$gateway = new SandboxMobileMoneyGateway((string) ($_ENV['PAYMENT_WEBHOOK_SECRET'] ?? getenv('PAYMENT_WEBHOOK_SECRET') ?: ''));
$service = new OrderService(
    $pdo, new OrderRepository($pdo), new DeliveryZoneRepository($pdo),
    new CouponRepository($pdo), $settings, new StockService($pdo, $audit),
    $cart, $gateway, $notifications, $audit, $logger
);
$count = $service->expirePendingOrders();
fwrite(STDOUT, sprintf("[%s] %d commande(s) expirée(s).\n", date(DATE_ATOM), $count));
