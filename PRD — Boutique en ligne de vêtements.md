# PRD — Boutique en ligne de vêtements

Nov 30, 2026 · @Mala Mala

## 1. Vision, objectifs et succès

La boutique permet à un client de Kinshasa de choisir un vêtement, le payer (Mobile Money, carte ou à la livraison) et le recevoir en moins de 48 h, pendant que le gérant pilote catalogue, stock et commandes depuis un back-office simple.

**Objectifs du produit**

- Vendre en ligne un catalogue de vêtements (homme, femme, enfant, accessoires) avec tailles, couleurs et stock par variante.
- Rendre le paiement local natif : M-Pesa, Airtel Money, Orange Money, paiement à la livraison.
- Réduire le temps de traitement d'une commande côté gérant à moins de 5 minutes.
- Donner une image professionnelle : site rapide sur mobile, photos soignées, confiance (politique de retour, contact visible).

**Indicateurs de succès (cibles initiales à valider avec le propriétaire)**

| Indicateur | Cible à 6 mois |
| --- | --- |
| Taux de conversion visiteurs → commandes | ≥ 1,5 % |
| Taux d'abandon du panier | ≤ 70 % |
| Part des commandes passées sur mobile | ≥ 80 % |
| Temps de chargement page produit (4G) | ≤ 3 s |
| Commandes livrées sans litige | ≥ 95 % |
| Délai commande → livraison (Kinshasa) | ≤ 48 h |

## 2. Contexte et problème

Aujourd'hui, la vente de vêtements à Kinshasa passe surtout par les marchés, les boutiques physiques et les ventes via WhatsApp et réseaux sociaux : peu de catalogue structuré, stock peu fiable, suivi de commande manuel.

**Problèmes à résoudre**

- Le client ne voit pas ce qui est réellement en stock (taille, couleur) et perd du temps en messages.
- Le paiement en ligne par carte est peu répandu ; le Mobile Money est le moyen dominant.
- Les prix sont en USD pour beaucoup de commerçants mais les clients raisonnent aussi en CDF.
- Le gérant gère commandes, stock et livraisons sur papier ou dans des discussions, avec des erreurs.
- La connexion est parfois lente ou instable : le site doit rester utilisable en 3G/4G.

**Hypothèses de travail** (à confirmer)

- Zone de livraison initiale : Kinshasa, par communes, avec tarif fixe par zone.
- Devise principale : USD, affichage du CDF indicatif avec un taux géré par l'admin.
- Langue : français d'abord ; anglais et lingala en V2.

## 3. Personas

| Persona | Contexte | Besoin principal | Frustration actuelle |
| --- | --- | --- | --- |
| Grace, 26 ans, employée de bureau | Mobile uniquement, paie par Mobile Money | Trouver des tenues pro et tendance, vite | Photos non fiables, ne sait pas si sa taille existe |
| Patrick, 34 ans, cadre | Commande depuis son travail, peu de temps | Acheter chemises et costumes sans se déplacer | Livraison incertaine, pas de suivi |
| Mama Josiane, 45 ans, mère de famille | Achète pour toute la famille, préfère payer à la livraison | Vêtements enfants, rentrée scolaire, bon prix | Méfiance envers le paiement en ligne |
| Diaspora (Europe/USA) | Offre des vêtements à la famille à Kinshasa | Payer par carte et faire livrer à un proche | Aucun site fiable avec livraison locale |
| Le gérant (admin) | Gère la boutique avec 1 à 3 employés | Savoir quoi préparer, quoi réapprovisionner | Stock et commandes dispersés |

## 4. Périmètre

Le MVP couvre le parcours complet achat → paiement → livraison et la gestion de base du gérant.

| Phase | Contenu |
| --- | --- |
| MVP (V1) | Catalogue avec variantes (taille/couleur), recherche et filtres, panier, compte client ou achat invité, checkout, paiement Mobile Money + à la livraison, suivi de commande, emails/SMS/WhatsApp de confirmation, back-office (produits, stock, commandes, clients, zones de livraison, promos simples), pages légales |
| V2 | Paiement par carte (diaspora), liste de souhaits, avis clients, codes promo avancés, multilingue (EN, lingala), tableau de bord de ventes détaillé, notifications push/WhatsApp automatisées |
| V3 | Application mobile, programme de fidélité, recommandations, multi-boutiques / points de retrait, intégration comptabilité |
| Hors périmètre | Marketplace multi-vendeurs, expédition internationale, retours automatisés avec remboursement en ligne (gérés manuellement au départ) |

## 5. Exigences fonctionnelles — client

Priorités : P0 = indispensable au lancement, P1 = important, P2 = souhaitable.

| ID | Exigence | Critère d'acceptation | Priorité |
| --- | --- | --- | --- |
| C-01 | Page d'accueil : bannières, nouveautés, catégories, meilleures ventes | Charge en ≤ 3 s sur 4G ; contenus modifiables par l'admin | P0 |
| C-02 | Catalogue par catégorie et sous-catégorie | Pagination 24 produits/page ; tri par prix, nouveauté | P0 |
| C-03 | Filtres : taille, couleur, prix, marque, disponibilité | Les filtres se combinent ; résultat à jour du stock | P0 |
| C-04 | Recherche avec suggestions | Tolère les fautes simples et les accents | P1 |
| C-05 | Fiche produit : galerie photos, description, guide des tailles, choix taille/couleur, stock par variante | Une variante épuisée est grisée ; prix en USD + CDF indicatif | P0 |
| C-06 | Panier persistant | Conservé après fermeture du navigateur ; modification quantités | P0 |
| C-07 | Compte client : inscription, connexion, mot de passe oublié, adresses, historique | Inscription par email ou téléphone | P0 |
| C-08 | Achat invité sans compte | Commande possible avec nom, téléphone, adresse | P0 |
| C-09 | Checkout en une page : adresse, zone de livraison, mode de paiement, récapitulatif | Frais de livraison calculés selon la commune | P0 |
| C-10 | Paiement Mobile Money (M-Pesa, Airtel Money, Orange Money) | Statut mis à jour automatiquement après confirmation | P0 |
| C-11 | Paiement à la livraison | Option limitée aux zones et montants autorisés par l'admin | P0 |
| C-12 | Confirmation de commande par email et SMS/WhatsApp | Envoyée en moins d'une minute | P0 |
| C-13 | Suivi de commande par statut | Page de suivi accessible par numéro de commande + téléphone | P1 |
| C-14 | Code promo | Un code, validité et plafond contrôlés | P1 |
| C-15 | Liste de souhaits | Ajout/retrait en un clic | P2 |
| C-16 | Avis et notes produits | Modération par l'admin | P2 |
| C-17 | Bouton WhatsApp « Commander / poser une question » | Message prérempli avec le produit | P1 |
| C-18 | Pages : à propos, contact, livraison et retours, CGV, confidentialité, FAQ | Accessibles depuis le pied de page | P0 |

## 6. Exigences fonctionnelles — administration

| ID | Exigence | Critère d'acceptation | Priorité |
| --- | --- | --- | --- |
| A-01 | Connexion sécurisée avec rôles (propriétaire, gérant, préparateur) | Chaque rôle voit uniquement ses modules | P0 |
| A-02 | CRUD produits avec variantes (taille, couleur, SKU, prix, stock) | Création d'un produit complet en moins de 3 minutes | P0 |
| A-03 | Upload de plusieurs photos par produit, réordonnables | Images redimensionnées automatiquement | P0 |
| A-04 | Gestion des catégories, marques et collections | Hiérarchie sur 2 niveaux | P0 |
| A-05 | Gestion du stock : entrées, sorties, alerte stock bas | Alerte quand stock ≤ seuil défini par variante | P0 |
| A-06 | Liste des commandes avec filtres par statut, date, paiement | Changement de statut en un clic avec historique | P0 |
| A-07 | Détail commande + bon de préparation/livraison imprimable (PDF) | Impression en un clic | P0 |
| A-08 | Zones et tarifs de livraison par commune | Modifiables sans intervention technique | P0 |
| A-09 | Taux de change USD/CDF et devise d'affichage | Taux modifiable, journalisé | P1 |
| A-10 | Codes promo et bannières de la page d'accueil | Activation/désactivation par dates | P1 |
| A-11 | Gestion des clients et de leur historique | Recherche par nom ou téléphone | P1 |
| A-12 | Tableau de bord : ventes du jour/semaine/mois, top produits, commandes à traiter | Chiffres cohérents avec les commandes payées | P1 |
| A-13 | Export CSV des commandes et produits | Fichier ouvrable dans Excel | P1 |
| A-14 | Journal d'audit des actions sensibles (prix, stock, remboursement) | Qui, quoi, quand | P1 |

## 7. Parcours clés et règles métier

**Parcours d'achat**

1. Le client arrive (réseaux sociaux, recherche, lien WhatsApp) sur une fiche produit ou une catégorie.
2. Il choisit taille et couleur, ajoute au panier.
3. Il passe au checkout (compte ou invité), renseigne commune et adresse ; les frais de livraison s'affichent.
4. Il choisit le paiement : Mobile Money (il valide sur son téléphone) ou à la livraison.
5. La commande est créée, le stock est réservé, la confirmation est envoyée.
6. Le gérant prépare, expédie ; le client suit le statut ; la livraison est confirmée.

**Statuts d'une commande**

| Statut | Signification | Transition suivante |
| --- | --- | --- |
| En attente de paiement | Mobile Money lancé, non confirmé | Payée ou Annulée (expiration 30 min) |
| Confirmée | Payée, ou à la livraison validée par téléphone | En préparation |
| En préparation | Articles prélevés en stock | Expédiée |
| Expédiée | Remise au livreur | Livrée ou Échec de livraison |
| Livrée | Reçue par le client (paiement encaissé si à la livraison) | Retour demandé |
| Annulée | Annulée par le client, l'admin ou expiration | Stock libéré |
| Remboursée | Remboursement effectué (manuel en V1) | Fin |

**Règles métier**

- Le stock est réservé à la création de la commande et libéré si le paiement n'est pas confirmé sous 30 minutes.
- Un prix est figé dans la commande au moment de l'achat (changer le catalogue ne modifie pas les anciennes commandes).
- Le paiement à la livraison exige une confirmation téléphonique ou WhatsApp avant préparation.
- Retour accepté sous 7 jours si l'article est non porté, avec étiquette ; modalités à valider par le propriétaire.
- Un client ne peut pas commander plus que le stock disponible d'une variante.

## 8. Exigences non fonctionnelles

| Catégorie | Exigence |
| --- | --- |
| Performance | Page produit ≤ 3 s sur 4G ; poids de page ≤ 1,5 Mo ; images en WebP avec chargement différé |
| Mobile first | Conçu d'abord pour écrans de 360 px ; boutons tactiles ≥ 44 px |
| Disponibilité | ≥ 99 % par mois hors maintenance planifiée |
| Sécurité | HTTPS partout, mots de passe hachés, protection CSRF/XSS/injection SQL, aucune donnée de carte stockée |
| Confidentialité | Données clients limitées au nécessaire ; page de confidentialité ; suppression de compte sur demande |
| Accessibilité | Contrastes lisibles, navigation clavier, textes alternatifs sur les images |
| SEO | URLs propres, balises meta, données structurées produit, sitemap |
| Compatibilité | Chrome, Safari, Firefox et navigateurs Android récents (2 dernières versions) |
| Sauvegarde | Sauvegarde quotidienne de la base, test de restauration mensuel |
| Maintenabilité | Code documenté, migrations versionnées, déploiement reproductible |

## 9. Roadmap, risques et questions ouvertes

**Roadmap indicative (à ajuster selon l'équipe)**

| Phase | Durée | Livrable |
| --- | --- | --- |
| Cadrage et design | 2 semaines | Maquettes mobile/desktop validées, catalogue initial préparé |
| MVP catalogue + panier | 4 semaines | Navigation, fiches produit, panier, comptes |
| Checkout + paiements | 3 semaines | Mobile Money, paiement à la livraison, notifications |
| Back-office | 3 semaines | Produits, stock, commandes, livraison |
| Recette et lancement | 2 semaines | Tests, correction, formation du gérant, mise en ligne |
| V2 | 6 à 8 semaines | Carte, avis, multilingue, tableau de bord avancé |

**Risques**

| Risque | Impact | Mitigation |
| --- | --- | --- |
| Intégration Mobile Money plus longue que prévu (contrat, tests marchands) | Lancement retardé | Lancer d'abord avec paiement à la livraison ; démarrer les démarches des opérateurs dès le cadrage |
| Stock en ligne désynchronisé du stock en boutique | Ruptures et clients mécontents | Un seul stock de référence, inventaire initial, alertes |
| Photos de mauvaise qualité | Faible conversion | Guide photo simple, compression automatique |
| Connexion lente des clients | Abandon | Pages légères, images optimisées, peu de JavaScript |
| Fraude à la commande (faux ordres à la livraison) | Perte de livraisons | Confirmation téléphonique, plafonds par zone, liste de blocage |

**Questions ouvertes pour le propriétaire**

- Quel opérateur ou agrégateur Mobile Money utiliser, et qui ouvre le compte marchand ?
- Livraison par un coursier interne ou un prestataire ? Quelles communes au lancement ?
- Prix en USD seulement, ou aussi en CDF encaissé ?
- Combien de produits et de variantes au lancement ?
- Nom de la boutique, logo et charte graphique existants ?
