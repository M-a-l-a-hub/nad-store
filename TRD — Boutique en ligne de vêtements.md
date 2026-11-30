# TRD — Boutique en ligne de vêtements

Nov 30, 2026 · @Mala Mala

## 1. Résumé technique et contraintes

La boutique est une application web PHP 8.3 rendue côté serveur (Slim 4 + Twig) sur PostgreSQL, avec un peu de JavaScript léger, déployée dans un conteneur et pensée pour des connexions mobiles lentes. Ce TRD décrit comment réaliser le PRD associé.

**Contraintes qui guident les choix**

- Mobile d'abord et réseau instable : rendu serveur, peu de JavaScript, images légères.
- Paiements locaux : Mobile Money via un agrégateur, avec confirmation asynchrone par webhook.
- Petite équipe : une seule application monolithique, simple à déployer et à maintenir.
- Coûts maîtrisés : hébergement et base gérés, pas d'infrastructure à administrer.
- Données financières : intégrité du stock et des paiements avant tout (transactions, idempotence).

**Décisions techniques**

| Décision | Choix | Raison |
| --- | --- | --- |
| Langage | PHP 8.3 | Maîtrisé, hébergement simple, typage moderne |
| Framework | Slim 4 + PHP-DI + Twig | Léger, routes et middlewares clairs, sans lourdeur |
| Base de données | PostgreSQL 16 | Transactions solides, JSONB, recherche plein texte |
| Accès données | PDO avec requêtes préparées | Pas d'ORM à apprendre, contrôle du SQL |
| Front | Tailwind CSS + Alpine.js | Mobile first, peu de JS |
| Migrations | Phinx | Schéma versionné |
| Images | Stockage objet compatible S3 (ex. Cloudflare R2) + traitement WebP | Disque du conteneur non persistant |
| Hébergement | Render (web service Docker) + Neon (PostgreSQL) | Déjà utilisé sur tes autres projets |

## 2. Architecture

Une application monolithique en couches : les contrôleurs restent minces, la logique métier vit dans des services, l'accès aux données dans des repositories.

```text
Navigateur (mobile / desktop)
        |  HTTPS
        v
[ Render : conteneur PHP 8.3 + Apache/Nginx ]
   Middlewares : HTTPS, session, CSRF, auth, rate limit, logs
   Controllers (Web, Admin, Webhooks)
        |
   Services métier : Catalogue, Panier, Commande, Stock,
                      Paiement, Livraison, Notification
        |
   Repositories (PDO)           Adaptateurs externes
        |                         - PaymentGateway (agrégateur Mobile Money)
        v                         - Mailer (email transactionnel)
[ Neon : PostgreSQL 16 ]          - Sms/WhatsApp (notifications)
                                  - Stockage objet S3 (images)

[ Render Cron Job ] : expiration des commandes non payées,
                      relance des paiements, sauvegarde logique
```

**Principes**

- Une seule base de vérité pour le stock ; réservation atomique à la commande.
- Les passerelles externes sont derrière des interfaces (`PaymentGatewayInterface`, `MailerInterface`) pour changer de fournisseur sans toucher au métier.
- Toutes les opérations commande + stock + paiement s'exécutent dans une transaction.
- Les webhooks sont idempotents : rejoués, ils ne créent aucun effet en double.
- Configuration uniquement par variables d'environnement (12-factor).

## 3. Structure du projet

```text
boutique/
├── public/                 # point d'entrée web
│   ├── index.php
│   └── assets/             # CSS/JS compilés
├── src/
│   ├── Controllers/        # Web/, Admin/, Webhook/
│   ├── Services/           # CatalogService, CartService, OrderService,
│   │                       # StockService, PaymentService, DeliveryService
│   ├── Repositories/       # ProductRepository, OrderRepository, ...
│   ├── Domain/             # entités, enums (OrderStatus, PaymentStatus)
│   ├── Gateways/           # MobileMoneyGateway, Mailer, SmsSender, Storage
│   ├── Middleware/         # Csrf, Auth, RoleGuard, RateLimit, SecurityHeaders
│   └── Support/            # Money, Slugger, Validator, ImageProcessor
├── templates/              # Twig : layout, catalogue, checkout, admin
├── db/migrations/          # Phinx
├── db/seeds/
├── tests/                  # Unit/, Integration/
├── bin/                    # scripts cron : expire-orders.php
├── .env.example
├── composer.json
├── Dockerfile
└── render.yaml
```

## 4. Modèle de données PostgreSQL

Les montants sont en `NUMERIC(12,2)`. Le stock disponible d'une variante est `stock_qty - reserved_qty`. Les lignes de commande copient le nom et le prix au moment de l'achat.

```sql
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE TABLE users (
  id BIGSERIAL PRIMARY KEY,
  email CITEXT UNIQUE,
  phone VARCHAR(20) UNIQUE,
  password_hash TEXT NOT NULL,
  full_name VARCHAR(120) NOT NULL,
  role VARCHAR(20) NOT NULL DEFAULT 'customer'
    CHECK (role IN ('customer','owner','manager','packer')),
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
  CHECK (email IS NOT NULL OR phone IS NOT NULL)
);

CREATE TABLE categories (
  id BIGSERIAL PRIMARY KEY,
  parent_id BIGINT REFERENCES categories(id) ON DELETE SET NULL,
  name VARCHAR(100) NOT NULL,
  slug VARCHAR(120) NOT NULL UNIQUE,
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
  brand_id BIGINT REFERENCES brands(id),
  name VARCHAR(200) NOT NULL,
  slug VARCHAR(220) NOT NULL UNIQUE,
  description TEXT,
  gender VARCHAR(10) CHECK (gender IN ('homme','femme','enfant','unisexe')),
  base_price NUMERIC(12,2) NOT NULL CHECK (base_price >= 0),
  currency CHAR(3) NOT NULL DEFAULT 'USD',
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
  position INT NOT NULL DEFAULT 0
);

CREATE TABLE delivery_zones (
  id BIGSERIAL PRIMARY KEY,
  commune VARCHAR(80) NOT NULL UNIQUE,
  fee NUMERIC(12,2) NOT NULL CHECK (fee >= 0),
  cod_allowed BOOLEAN NOT NULL DEFAULT TRUE,
  cod_max_amount NUMERIC(12,2),
  is_active BOOLEAN NOT NULL DEFAULT TRUE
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
  user_id BIGINT REFERENCES users(id),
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
  coupon_id BIGINT REFERENCES coupons(id),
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
  order_id BIGINT NOT NULL REFERENCES orders(id),
  provider VARCHAR(30) NOT NULL,
  provider_ref VARCHAR(100) UNIQUE,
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
  changed_by BIGINT REFERENCES users(id),
  note TEXT,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE stock_movements (
  id BIGSERIAL PRIMARY KEY,
  variant_id BIGINT NOT NULL REFERENCES product_variants(id),
  delta INT NOT NULL,
  reason VARCHAR(30) NOT NULL
    CHECK (reason IN ('purchase','sale','cancel','adjustment','return')),
  order_id BIGINT REFERENCES orders(id),
  user_id BIGINT REFERENCES users(id),
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE settings (
  key VARCHAR(60) PRIMARY KEY,
  value TEXT NOT NULL,
  updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
);

CREATE TABLE audit_logs (
  id BIGSERIAL PRIMARY KEY,
  user_id BIGINT REFERENCES users(id),
  action VARCHAR(60) NOT NULL,
  entity VARCHAR(40),
  entity_id BIGINT,
  details JSONB,
  ip INET,
  created_at TIMESTAMPTZ NOT NULL DEFAULT now()
);
```

**Réservation atomique du stock** (une requête par ligne, dans la transaction de commande ; 0 ligne modifiée = rupture) :

```sql
UPDATE product_variants
SET reserved_qty = reserved_qty + :qty
WHERE id = :variant_id
  AND stock_qty - reserved_qty >= :qty;
```

À l'expédition : `stock_qty -= qty` et `reserved_qty -= qty`. À l'annulation ou l'expiration : `reserved_qty -= qty`.

## 5. Routes et endpoints

Rendu serveur : les routes retournent du HTML, sauf les endpoints JSON légers (panier, recherche) et les webhooks.

| Méthode | Route | Description | Accès |
| --- | --- | --- | --- |
| GET | `/` | Accueil | Public |
| GET | `/c/{slug}` | Catégorie avec filtres et tri (`?taille=&couleur=&prix_min=&prix_max=&page=`) | Public |
| GET | `/p/{slug}` | Fiche produit | Public |
| GET | `/recherche` | Recherche (`?q=`) | Public |
| GET | `/api/suggestions` | Suggestions de recherche (JSON) | Public |
| GET | `/panier` | Voir le panier | Public |
| POST | `/panier/ajouter` | Ajouter une variante | Public + CSRF |
| POST | `/panier/modifier` | Changer une quantité | Public + CSRF |
| POST | `/panier/supprimer` | Retirer une ligne | Public + CSRF |
| GET | `/commande` | Page checkout | Public |
| POST | `/commande` | Créer la commande + réservation du stock | Public + CSRF |
| GET | `/commande/{numero}/paiement` | Écran d'attente du paiement Mobile Money | Propriétaire de la commande |
| GET | `/api/commande/{numero}/statut` | Statut pour le polling du paiement (JSON) | Propriétaire de la commande |
| GET | `/suivi` | Suivi par numéro + téléphone | Public |
| POST | `/webhooks/paiement/{provider}` | Notification de paiement | Signature vérifiée |
| POST | `/inscription`, `/connexion`, `/deconnexion` | Authentification | Public + CSRF |
| POST | `/mot-de-passe/oublie` | Demande de réinitialisation | Public + rate limit |
| GET | `/compte`, `/compte/commandes`, `/compte/adresses` | Espace client | Client |
| GET | `/admin` | Tableau de bord | Admin |
| GET/POST | `/admin/produits`, `/admin/produits/{id}` | CRUD produits et variantes | Owner, manager |
| POST | `/admin/produits/{id}/images` | Upload d'images | Owner, manager |
| GET/POST | `/admin/stock` | Mouvements et alertes | Owner, manager |
| GET | `/admin/commandes`, `/admin/commandes/{id}` | Liste et détail | Admin (tous rôles) |
| POST | `/admin/commandes/{id}/statut` | Changer le statut | Admin (selon rôle) |
| GET | `/admin/commandes/{id}/bon.pdf` | Bon de livraison | Admin |
| GET/POST | `/admin/livraison`, `/admin/promos`, `/admin/parametres` | Zones, promos, taux de change | Owner, manager |
| GET | `/admin/export/commandes.csv` | Export | Owner, manager |

## 6. Paiement, Mobile Money et devises

Le Mobile Money passe par un agrégateur de paiement unique, derrière une interface commune. Le choix du fournisseur (par exemple FlexPay ou PawaPay) et ses paramètres exacts d'API restent à valider avec le propriétaire avant développement.

```php
interface PaymentGatewayInterface
{
    // Lance une demande de paiement (push USSD sur le téléphone du client)
    public function initiate(Order $order, string $phone, string $operator): PaymentResult;

    // Vérifie la signature et décode la notification reçue
    public function parseWebhook(ServerRequestInterface $request): WebhookEvent;

    // Interroge l'état d'un paiement (réconciliation)
    public function status(string $providerRef): PaymentStatus;
}
```

**Flux Mobile Money**

1. `POST /commande` crée la commande (`pending_payment`), réserve le stock et fixe `expires_at = now() + 30 min`.
2. Le service appelle `initiate()` ; une ligne `payments` est créée (`initiated` puis `pending`).
3. Le client valide avec son code sur son téléphone ; la page d'attente interroge `/api/commande/{numero}/statut` toutes les 3 secondes.
4. L'agrégateur appelle `/webhooks/paiement/{provider}` : on vérifie la signature, le montant, la devise et la référence, puis, dans une transaction, `payments.status = succeeded` et `orders.status = confirmed`.
5. Si aucun webhook n'arrive, le cron appelle `status()` pour réconcilier avant d'expirer la commande.

**Règles d'intégrité**

- Idempotence : `provider_ref` est unique ; un webhook rejoué ne change rien.
- Le montant du webhook doit égaler `orders.total` ; sinon la commande est marquée pour vérification manuelle et l'admin est alerté.
- Le cron `bin/expire-orders.php` (toutes les 5 minutes) annule les commandes `pending_payment` expirées et libère `reserved_qty`.
- Paiement à la livraison : commande `confirmed` après validation téléphonique par l'admin, encaissé par le livreur, enregistré à la livraison.
- Carte (V2) : redirection vers la page hébergée du fournisseur ; aucune donnée de carte ne touche le serveur.

**Devises**

- Prix de référence en USD ; CDF indicatif = USD × taux (`settings.usd_cdf_rate`), modifiable par l'admin.
- Le taux utilisé est copié dans `orders.usd_cdf_rate` pour garder la trace de la commande.
- Calcul monétaire en `NUMERIC` côté base et via une classe `Money` côté PHP, jamais en `float`.

## 7. Sécurité

| Domaine | Mesure |
| --- | --- |
| Transport | HTTPS obligatoire, HSTS, cookies `Secure`, `HttpOnly`, `SameSite=Lax` |
| Mots de passe | `password_hash()` avec Argon2id, minimum 8 caractères, réinitialisation par jeton à usage unique (expiration 1 h) |
| Sessions | Régénération de l'ID à la connexion, expiration d'inactivité, déconnexion côté serveur |
| CSRF | Jeton sur tous les formulaires POST |
| Injection SQL | PDO, requêtes préparées uniquement, jamais de SQL concaténé |
| XSS | Twig avec échappement automatique ; en-tête `Content-Security-Policy` |
| Autorisation | Middleware par rôle ; vérification de propriété de la commande sur chaque accès client |
| Force brute | Limitation de débit sur connexion, inscription, mot de passe oublié, suivi de commande |
| Uploads | Types MIME vérifiés, taille maximale 5 Mo, réencodage WebP, noms de fichiers générés |
| Webhooks | Signature vérifiée, horodatage contrôlé, liste d'IP si fournie par le prestataire |
| Secrets | Variables d'environnement Render, jamais dans le dépôt Git |
| Données | Aucune donnée de carte ni code PIN stocké ; journaux sans données personnelles sensibles |
| Audit | Table `audit_logs` pour prix, stock, remboursements, changements de rôle |
| Dépendances | `composer audit` en CI, mises à jour mensuelles |

## 8. Performance, images et SEO

**Performance (objectif : page produit ≤ 3 s sur 4G)**

- Images : à l'upload, génération de 3 tailles (400, 800, 1200 px) en WebP, `srcset` et `loading="lazy"`, qualité 80.
- CSS Tailwind purgé et minifié (< 30 Ko), JavaScript limité à Alpine.js et quelques scripts (< 50 Ko).
- Compression gzip/Brotli, en-têtes de cache longs sur `/assets` avec nom de fichier hashé.
- OPcache activé en production ; cache applicatif des pages d'accueil et de catégories (60 s) via fichier ou Redis si nécessaire.
- Index SQL sur catégorie, statut, date ; pagination par `LIMIT/OFFSET` (24 produits) ; pas de requête dans les boucles.
- Prévoir un CDN devant les images (R2 ou Cloudflare) pour réduire la latence.

**SEO**

- URLs lisibles (`/p/chemise-lin-blanche`), balises `title` et `meta description` par page.
- Données structurées JSON-LD `Product` (prix, devise, disponibilité) et `BreadcrumbList`.
- `sitemap.xml` généré par script, `robots.txt`, balise `canonical` sur les pages filtrées.
- Balises Open Graph pour un bon aperçu des liens partagés sur WhatsApp et Facebook.

## 9. Déploiement, tests et observabilité

**Environnements**

| Environnement | Hébergement | Base | Usage |
| --- | --- | --- | --- |
| Local | Docker Compose | PostgreSQL local | Développement |
| Staging | Render (service séparé) | Branche Neon dédiée | Recette, tests de paiement en sandbox |
| Production | Render | Neon (branche principale) | Boutique réelle |

**Variables d'environnement principales**

```text
APP_ENV, APP_URL, APP_KEY
DATABASE_URL
S3_ENDPOINT, S3_BUCKET, S3_KEY, S3_SECRET, S3_PUBLIC_URL
PAYMENT_PROVIDER, PAYMENT_API_KEY, PAYMENT_WEBHOOK_SECRET, PAYMENT_MERCHANT_ID
MAIL_API_KEY, MAIL_FROM
SMS_API_KEY, WHATSAPP_TOKEN
SENTRY_DSN
```

**Pipeline CI/CD (GitHub Actions → Render)**

1. Sur chaque pull request : `composer install`, `composer audit`, analyse statique (PHPStan niveau 6), tests PHPUnit sur une base PostgreSQL de test.
2. Merge sur `develop` : déploiement automatique en staging, migrations Phinx exécutées au démarrage.
3. Merge sur `main` : déploiement en production après validation manuelle.

**Tests**

| Niveau | Cible | Outil |
| --- | --- | --- |
| Unitaire | `Money`, calcul des totaux, règles de statut, coupons | PHPUnit |
| Intégration | Réservation de stock concurrente, création de commande, webhook rejoué, expiration | PHPUnit + base de test |
| Bout en bout | Parcours d'achat mobile, paiement à la livraison, admin | Playwright |
| Charge | 50 utilisateurs simultanés sur catalogue et checkout | k6 |

**Observabilité et exploitation**

- Logs structurés (Monolog, JSON) avec identifiant de requête ; erreurs envoyées à Sentry.
- Surveillance de disponibilité (UptimeRobot ou équivalent) sur `/santé` et la page d'accueil.
- Alertes : webhook en échec, paiement incohérent, stock négatif impossible, taux d'erreur 5xx.
- Sauvegardes : restauration à un instant donné de Neon + export logique quotidien ; test de restauration chaque mois.
- Procédure de retour arrière : redéploiement de la version précédente sur Render ; migrations rétro-compatibles.

## 10. Plan de livraison par sprints

Sprints de 2 semaines ; durées à ajuster selon le nombre de développeurs.

| Sprint | Objectif | Livrables | Critère de fin |
| --- | --- | --- | --- |
| 0 | Socle | Dépôt, Docker, Slim + Twig, CI, migrations, déploiement staging vide | Page d'accueil en ligne sur staging |
| 1 | Catalogue | Catégories, produits, variantes, images, fiches produit, filtres | 100 produits de test navigables |
| 2 | Panier et comptes | Panier persistant, inscription, connexion, adresses, recherche | Panier conservé entre visites |
| 3 | Commande | Checkout, zones de livraison, réservation du stock, paiement à la livraison, emails | Commande de bout en bout sans paiement en ligne |
| 4 | Paiement | Interface passerelle, Mobile Money en sandbox, webhook, cron d'expiration, réconciliation | Paiement test validé et rejoué sans doublon |
| 5 | Back-office | Produits, stock, commandes, bon de livraison, promos, paramètres | Le gérant traite une commande seul |
| 6 | Qualité | Performance, SEO, sécurité, tests de charge, pages légales, formation | Recette validée par le propriétaire |
| 7 | Lancement | Production, passage des paiements en réel, surveillance, plan de retour arrière | Boutique ouverte au public |

**Critères de prêt pour la production**

- Tous les cas P0 du PRD (C-01 à C-12, C-18, A-01 à A-08) sont livrés et testés.
- Un paiement réel de test a été effectué et remboursé manuellement.
- Une restauration de sauvegarde a été testée.
- Les en-têtes de sécurité et le certificat HTTPS sont validés.
