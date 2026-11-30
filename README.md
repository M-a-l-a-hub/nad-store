# NAD’STORE — Boutique en ligne

Application e-commerce PHP 8.3 / Slim 4 / Twig / PostgreSQL 16, pensée mobile-first pour Kinshasa.

## Démarrage local avec Docker

1. Copier la configuration :
   ```bash
   cp .env.example .env
   ```
2. Construire et démarrer l'application et PostgreSQL :
   ```bash
   docker compose up -d --build
   ```
3. Charger le catalogue de démonstration et les zones de livraison :
   ```bash
   docker compose exec app php bin/seed-demo.php
   ```
4. Créer le compte propriétaire (remplacer les valeurs par les vraies coordonnées) :
   ```bash
   docker compose exec -it app php bin/create-admin.php "Nom du propriétaire" admin@example.com +243XXXXXXXXX
   ```
   Le mot de passe est demandé de façon masquée. Pour ne pas utiliser un e-mail ou un téléphone, transmettre `-` à la place.
5. Ouvrir [http://localhost:8080](http://localhost:8080).

Les migrations sont exécutées au démarrage du conteneur. Les données du catalogue de démonstration (produits, prix, stocks, communes et frais) sont des exemples : il faut les vérifier et les remplacer avant toute ouverture au public.

## Comptes et administration

- Connexion : `/connexion`
- Tableau de bord : `/admin`
- Produits et variantes : `/admin/produits`
- Catégories : `/admin/categories`
- Stock : `/admin/stock`
- Commandes : `/admin/commandes`
- Zones de livraison : `/admin/livraison`
- Codes promotionnels : `/admin/promotions`
- Bannières : `/admin/bannieres`
- Paramètres et taux USD/CDF : `/admin/parametres`

## Paiements et notifications

Le connecteur présent dans cette version est volontairement **sandbox**. Il ne débite aucun portefeuille Mobile Money. Avant d'activer M-Pesa, Airtel Money ou Orange Money en production, il faut choisir le prestataire, obtenir les identifiants marchands, intégrer son API réelle et vérifier la signature des webhooks selon sa documentation.

Le paiement à la livraison est disponible dans les zones configurées, sous réserve des règles commerciales à confirmer. Les e-mails, SMS et WhatsApp sont actuellement journalisés en mode démonstration ; aucun message externe n'est envoyé tant qu'un fournisseur n'est pas configuré.

## Tâches d'exploitation

- Expiration des commandes en attente : `php bin/expire-orders.php` (prévu pour le cron Render toutes les 5 minutes).
- Tests rapides : `composer test`.
- Analyse statique : `composer analyse`.
- Construction CSS/JS : `npm ci && npm run build`.

## Déploiement Render + Neon

Le service web utilise le Dockerfile et exécute les migrations au démarrage. Le cron est défini dans `render.yaml`. Configurer au minimum `DATABASE_URL`, `APP_URL` et `PAYMENT_WEBHOOK_SECRET` dans Render. Ajouter le numéro WhatsApp officiel seulement après validation par le propriétaire.

Ne pas configurer le paiement en réel avant l'intégration du fournisseur et un test marchand de bout en bout. Le catalogue de démonstration n'est pas un inventaire réel.
