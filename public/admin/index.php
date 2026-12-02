<?php
declare(strict_types=1);

/**
 * NAD'STORE private catalogue administration.
 * Uses the existing PostgreSQL users/products schema and owner/manager roles.
 */
session_name('nadstore_admin');
session_set_cookie_params(['httponly' => true, 'secure' => (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'), 'samesite' => 'Lax', 'path' => '/admin']);
session_start();

function h(mixed $v): string { return htmlspecialchars((string)$v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function redirect(string $to): never { header('Location: ' . $to); exit; }
function csrf(): string { if (empty($_SESSION['_csrf'])) $_SESSION['_csrf'] = bin2hex(random_bytes(32)); return $_SESSION['_csrf']; }
function verifyCsrf(): void {
    if (!hash_equals((string)($_SESSION['_csrf'] ?? ''), (string)($_POST['_csrf'] ?? ''))) {
        http_response_code(419); exit('Session expirée. Rechargez la page et réessayez.');
    }
}
function db(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) return $pdo;
    $url = getenv('DATABASE_URL') ?: '';
    if ($url === '') throw new RuntimeException('DATABASE_URL est absent de la configuration.');
    $parts = parse_url($url);
    if (!$parts || empty($parts['host']) || empty($parts['path'])) throw new RuntimeException('DATABASE_URL invalide.');
    $query = []; parse_str($parts['query'] ?? '', $query);
    $dsn = 'pgsql:host='.$parts['host'].';port='.($parts['port'] ?? 5432).';dbname='.ltrim($parts['path'], '/');
    if (!empty($query['sslmode'])) $dsn .= ';sslmode='.$query['sslmode'];
    $pdo = new PDO($dsn, rawurldecode($parts['user'] ?? ''), rawurldecode($parts['pass'] ?? ''), [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    return $pdo;
}
function adminUser(): ?array {
    if (empty($_SESSION['admin_uid'])) return null;
    $q = db()->prepare("SELECT id, full_name, role FROM users WHERE id = :id AND is_active = TRUE AND role IN ('owner','manager')");
    $q->execute(['id' => (int)$_SESSION['admin_uid']]);
    $u = $q->fetch();
    if (!$u) unset($_SESSION['admin_uid']);
    return $u ?: null;
}
function layout(string $title, string $body, ?array $user): void {
    $token = h(csrf());
    echo '<!doctype html><html lang="fr"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'.h($title).' · NAD\'STORE Admin</title><style>
    :root{--ink:#171717;--muted:#777;--line:#e9e5df;--paper:#faf8f5;--accent:#a84e35;--green:#246b4b}
    *{box-sizing:border-box}body{margin:0;background:var(--paper);color:var(--ink);font:15px/1.5 Inter,system-ui,sans-serif}
    a{color:inherit}button,.btn{border:0;border-radius:9px;background:var(--ink);color:white;padding:11px 16px;font-weight:600;text-decoration:none;cursor:pointer;display:inline-block}
    .btn-light{background:white;color:var(--ink);border:1px solid var(--line)}.btn-red{background:#9f3029}
    header{background:white;border-bottom:1px solid var(--line);padding:14px 4vw;display:flex;justify-content:space-between;align-items:center;gap:16px}
    .brand{font-weight:850;letter-spacing:.12em}.brand small{display:block;color:var(--muted);font-size:10px;letter-spacing:.2em}
    nav{display:flex;gap:16px;align-items:center;flex-wrap:wrap}nav a{text-decoration:none;font-size:13px}
    main{max-width:1200px;margin:32px auto;padding:0 22px}.top{display:flex;justify-content:space-between;align-items:center;gap:16px;margin-bottom:22px}
    h1{font-size:28px;margin:0 0 4px}h2{font-size:19px;margin:0 0 14px}.muted{color:var(--muted)}.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:14px}
    .panel,.stat{background:white;border:1px solid var(--line);border-radius:14px;padding:18px}.stat b{display:block;font-size:27px}.stat span{color:var(--muted);font-size:13px}
    .tablewrap{overflow:auto;background:white;border:1px solid var(--line);border-radius:14px}table{border-collapse:collapse;width:100%;min-width:720px}th,td{padding:12px 14px;text-align:left;border-bottom:1px solid var(--line);font-size:13px}th{color:var(--muted);font-weight:600;background:#fcfbf9}
    .product{display:flex;align-items:center;gap:12px}.product img{width:54px;height:68px;object-fit:cover;border-radius:7px;background:#eee}
    label{display:block;font-size:13px;font-weight:650;margin:13px 0 6px}input,select,textarea{width:100%;padding:11px 12px;border:1px solid #dcd6ce;border-radius:9px;background:white;font:inherit;min-height:42px}textarea{min-height:90px}
    .formgrid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0 16px}.full{grid-column:1/-1}.actions{display:flex;gap:9px;flex-wrap:wrap;margin-top:18px}
    .tag{font-size:11px;padding:4px 8px;border-radius:30px;background:#f2eee8}.tag.ok{background:#e6f4eb;color:var(--green)}.tag.warn{background:#fff1db;color:#8a5811}
    .notice{padding:12px 14px;background:#fff4df;border:1px solid #f0dfbb;border-radius:10px;margin:12px 0}.success{background:#eaf5ed;border-color:#cce5d2}
    .variant{border:1px solid var(--line);border-radius:10px;padding:14px;margin:10px 0}.login{max-width:440px;margin:8vh auto;padding:26px}
    @media(max-width:650px){header{align-items:flex-start;flex-direction:column}.top{align-items:flex-start;flex-direction:column}.formgrid{grid-template-columns:1fr}.full{grid-column:auto}main{margin:20px auto;padding:0 14px}}
    </style></head><body><header><div class="brand">NAD\'STORE <small>ESPACE ADMINISTRATION</small></div>';
    if ($user) echo '<nav><a href="/admin/">Tableau de bord</a><a href="/admin/?page=products">Produits</a><a href="/admin/?page=logout">Déconnexion</a></nav>';
    echo '</header><main>'.$body.'</main></body></html>';
}
try {
    $pdo = db();
    $user = adminUser();
    $page = (string)($_GET['page'] ?? 'dashboard');

    if ($page === 'logout' && $user) {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') { verifyCsrf(); $_SESSION = []; session_regenerate_id(true); redirect('/admin/'); }
        layout('Déconnexion', '<section class="panel login"><h1>Déconnexion</h1><p>Souhaitez-vous fermer votre session administrateur ?</p><form method="post"><input type="hidden" name="_csrf" value="'.h(csrf()).'"><button>Se déconnecter</button></form></section>', $user); exit;
    }

    if (!$user) {
        $ownerCount = (int)$pdo->query("SELECT COUNT(*) FROM users WHERE role IN ('owner','manager')")->fetchColumn();
        $setup = $ownerCount === 0;
        $error = '';
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            verifyCsrf();
            if ($setup) {
                $provided = (string)($_POST['setup_key'] ?? '');
                $expected = (string)(getenv('ADMIN_SETUP_KEY') ?: '');
                if ($expected === '' || !hash_equals($expected, $provided)) $error = 'Clé de configuration incorrecte. Vérifiez ADMIN_SETUP_KEY dans Render.';
                else {
                    $name = trim((string)($_POST['name'] ?? ''));
                    $email = strtolower(trim((string)($_POST['email'] ?? '')));
                    $password = (string)($_POST['password'] ?? '');
                    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 12) $error = 'Nom, email valide et mot de passe de 12 caractères minimum requis.';
                    else {
                        $q=$pdo->prepare("INSERT INTO users(email,password_hash,full_name,role,is_active) VALUES(:email,:hash,:name,'owner',TRUE) RETURNING id");
                        $q->execute(['email'=>$email,'hash'=>password_hash($password,PASSWORD_ARGON2ID),'name'=>$name]);
                        session_regenerate_id(true); $_SESSION['admin_uid']=(int)$q->fetchColumn(); redirect('/admin/');
                    }
                }
            } else {
                $email = strtolower(trim((string)($_POST['email'] ?? '')));
                $password = (string)($_POST['password'] ?? '');
                $q=$pdo->prepare("SELECT id,password_hash FROM users WHERE email=:email AND is_active=TRUE AND role IN ('owner','manager') LIMIT 1");
                $q->execute(['email'=>$email]); $record=$q->fetch();
                if ($record && password_verify($password,(string)$record['password_hash'])) { session_regenerate_id(true); $_SESSION['admin_uid']=(int)$record['id']; redirect('/admin/'); }
                $error='Identifiants incorrects.';
            }
        }
        $heading = $setup ? 'Créer le compte propriétaire' : 'Connexion administrateur';
        $fields = $setup
            ? '<label>Clé de configuration Render</label><input name="setup_key" type="password" required><label>Nom complet</label><input name="name" required><label>Email</label><input name="email" type="email" required><label>Mot de passe (12 caractères minimum)</label><input name="password" type="password" minlength="12" required>'
            : '<label>Email administrateur</label><input name="email" type="email" required><label>Mot de passe</label><input name="password" type="password" required>';
        $body='<section class="panel login"><h1>'.h($heading).'</h1><p class="muted">'.($setup?'Premier démarrage sécurisé : créez votre compte propriétaire.':'Connectez-vous avec votre compte propriétaire ou gérant.').'</p>'.($error?'<div class="notice">'.h($error).'</div>':'').'<form method="post"><input type="hidden" name="_csrf" value="'.h(csrf()).'">'.$fields.'<div class="actions"><button>'.($setup?'Créer mon compte':'Se connecter').'</button></div></form></section>';
        layout($heading,$body,null); exit;
    }

    if (!in_array($user['role'], ['owner','manager'], true)) { http_response_code(403); exit('Accès interdit.'); }

    if ($page === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        verifyCsrf();
        $id=(int)($_POST['id']??0); $name=trim((string)($_POST['name']??'')); $price=(float)($_POST['base_price']??0);
        $category=(int)($_POST['category_id']??0); $gender=(string)($_POST['gender']??'unisexe');
        if ($id<1 || $name==='' || $price<=0 || $category<1 || !in_array($gender,['homme','femme','enfant','unisexe'],true)) throw new InvalidArgumentException('Complétez le nom, la catégorie et un prix supérieur à zéro.');
        $pdo->beginTransaction();
        $q=$pdo->prepare("UPDATE products SET name=:name,slug=:slug,description=:description,category_id=:category,gender=:gender,base_price=:price,currency='USD',is_active=:active,updated_at=now() WHERE id=:id");
        $slug=trim((string)($_POST['slug']??'')); if($slug==='') $slug=trim(preg_replace('/[^a-z0-9]+/','-',strtolower(iconv('UTF-8','ASCII//TRANSLIT',$name))),'-');
        $q->execute(['name'=>$name,'slug'=>$slug,'description'=>trim((string)($_POST['description']??'')),'category'=>$category,'gender'=>$gender,'price'=>$price,'active'=>isset($_POST['is_active']),'id'=>$id]);
        $img=(int)($_POST['image_id']??0); $alt=trim((string)($_POST['image_alt']??$name));
        if($img>0){$q=$pdo->prepare('UPDATE product_images SET alt_text=:alt WHERE id=:id AND product_id=:pid');$q->execute(['alt'=>$alt,'id'=>$img,'pid'=>$id]);}
        $q=$pdo->prepare("SELECT id,sku FROM product_variants WHERE product_id=:pid");$q->execute(['pid'=>$id]);$existing=$q->fetchAll();
        $seen=[];
        foreach(($_POST['variants']??[]) as $v){
            $vid=(int)($v['id']??0);$size=trim((string)($v['size']??''));$color=trim((string)($v['color']??''));$hex=trim((string)($v['hex']??'#111111'));
            $stock=max(0,(int)($v['stock']??0));$threshold=max(0,(int)($v['threshold']??2));$override=trim((string)($v['price']??''));
            if($size===''||$color==='') continue;
            if(!preg_match('/^#[0-9a-fA-F]{6}$/',$hex)) $hex='#111111';
            $priceOverride=$override===''?null:max(0,(float)$override);
            if($vid>0){
                $q=$pdo->prepare("UPDATE product_variants SET size=:size,color=:color,color_hex=:hex,stock_qty=GREATEST(:stock,reserved_qty),low_stock_threshold=:threshold,price_override=:price WHERE id=:id AND product_id=:pid");
                $q->execute(['size'=>$size,'color'=>$color,'hex'=>$hex,'stock'=>$stock,'threshold'=>$threshold,'price'=>$priceOverride,'id'=>$vid,'pid'=>$id]);$seen[]=$vid;
            } else {
                $sku='NAD-'.$id.'-'.strtoupper(bin2hex(random_bytes(4)));
                $q=$pdo->prepare("INSERT INTO product_variants(product_id,sku,size,color,color_hex,stock_qty,low_stock_threshold,price_override) VALUES(:pid,:sku,:size,:color,:hex,:stock,:threshold,:price) RETURNING id");
                $q->execute(['pid'=>$id,'sku'=>$sku,'size'=>$size,'color'=>$color,'hex'=>$hex,'stock'=>$stock,'threshold'=>$threshold,'price'=>$priceOverride]);$seen[]=(int)$q->fetchColumn();
            }
        }
        $pdo->commit(); redirect('/admin/?page=edit&id='.$id.'&saved=1');
    }

    if ($page === 'edit') {
        $id=(int)($_GET['id']??0);$q=$pdo->prepare("SELECT p.*,c.name AS category_name,(SELECT id FROM product_images WHERE product_id=p.id ORDER BY position,id LIMIT 1) AS image_id,(SELECT url FROM product_images WHERE product_id=p.id ORDER BY position,id LIMIT 1) AS image_url,(SELECT alt_text FROM product_images WHERE product_id=p.id ORDER BY position,id LIMIT 1) AS image_alt FROM products p JOIN categories c ON c.id=p.category_id WHERE p.id=:id");
        $q->execute(['id'=>$id]);$p=$q->fetch();if(!$p)throw new RuntimeException('Article introuvable.');
        $cats=$pdo->query('SELECT id,name FROM categories WHERE is_active=TRUE ORDER BY position,name')->fetchAll();
        $variants=$pdo->prepare('SELECT * FROM product_variants WHERE product_id=:id ORDER BY id');$variants->execute(['id'=>$id]);
        $categoryOptions='';foreach($cats as $c)$categoryOptions.='<option value="'.(int)$c['id'].'"'.((int)$c['id']===(int)$p['category_id']?' selected':'').'>'.h($c['name']).'</option>';
        $genderOptions='';foreach(['femme'=>'Femme','homme'=>'Homme','enfant'=>'Enfant','unisexe'=>'Unisexe'] as $k=>$v)$genderOptions.='<option value="'.$k.'"'.($p['gender']===$k?' selected':'').'>'.$v.'</option>';
        $variantHtml='';foreach($variants as $v)$variantHtml.='<div class="variant"><input type="hidden" name="variants['.(int)$v['id'].'][id]" value="'.(int)$v['id'].'"><div class="formgrid"><div><label>Taille</label><input name="variants['.(int)$v['id'].'][size]" value="'.h($v['size']).'"></div><div><label>Couleur</label><input name="variants['.(int)$v['id'].'][color]" value="'.h($v['color']).'"></div><div><label>Code couleur</label><input name="variants['.(int)$v['id'].'][hex]" value="'.h($v['color_hex']).'"></div><div><label>Stock total</label><input type="number" min="'.(int)$v['reserved_qty'].'" name="variants['.(int)$v['id'].'][stock]" value="'.(int)$v['stock_qty'].'"></div><div><label>Seuil alerte</label><input type="number" min="0" name="variants['.(int)$v['id'].'][threshold]" value="'.(int)$v['low_stock_threshold'].'"></div><div><label>Prix spécifique (vide = prix article)</label><input type="number" step=".01" min="0" name="variants['.(int)$v['id'].'][price]" value="'.h($v['price_override']).'"></div></div></div>';
        $newIndex=900001;
        $variantHtml.='<div class="variant"><strong>Ajouter une variante</strong><div class="formgrid"><div><label>Taille</label><input name="variants[new][size]" placeholder="Ex. M, 38, Unique"></div><div><label>Couleur</label><input name="variants[new][color]" placeholder="Ex. Noir"></div><div><label>Code couleur</label><input name="variants[new][hex]" value="#111111"></div><div><label>Stock initial</label><input type="number" min="0" name="variants[new][stock]" value="0"></div><div><label>Seuil alerte</label><input type="number" min="0" name="variants[new][threshold]" value="2"></div><div><label>Prix spécifique (facultatif)</label><input type="number" step=".01" min="0" name="variants[new][price]"></div></div></div>';
        $img=$p['image_url']?'<img src="'.h($p['image_url']).'" alt="" style="width:130px;height:160px;object-fit:cover;border-radius:10px">':'';
        $body='<div class="top"><div><h1>Modifier un article</h1><p class="muted">Mettez à jour les informations et les variantes.</p></div><a class="btn btn-light" href="/admin/?page=products">Retour au catalogue</a></div>'.(!empty($_GET['saved'])?'<div class="notice success">Modifications enregistrées.</div>':'').'<form class="panel" method="post" action="/admin/?page=save"><input type="hidden" name="_csrf" value="'.$token.'"><input type="hidden" name="id" value="'.$id.'"><input type="hidden" name="image_id" value="'.(int)$p['image_id'].'"><div class="product">'.$img.'<div><strong>'.h($p['name']).'</strong><div class="muted">ID '.$id.' · '.h($p['slug']).'</div></div></div><div class="formgrid"><div class="full"><label>Nom commercial</label><input name="name" value="'.h($p['name']).'" required></div><div><label>Slug URL</label><input name="slug" value="'.h($p['slug']).'" required></div><div><label>Catégorie</label><select name="category_id">'.$categoryOptions.'</select></div><div><label>Public</label><select name="gender">'.$genderOptions.'</select></div><div><label>Prix de vente (USD)</label><input type="number" name="base_price" min=".01" step=".01" value="'.h($p['base_price']).'" required></div><div class="full"><label>Description</label><textarea name="description">'.h($p['description']).'</textarea></div><div class="full"><label>Texte alternatif de la photo</label><input name="image_alt" value="'.h($p['image_alt']).'"></div></div><h2 style="margin-top:26px">Tailles, couleurs et stocks</h2><p class="muted">Le stock saisi représente le stock total, y compris les quantités déjà réservées. Une variante correspond à une combinaison taille + couleur.</p>'.$variantHtml.'<label><input type="checkbox" name="is_active" value="1" style="width:auto;min-height:auto" '.($p['is_active']?'checked':'').'> Article visible dans la boutique</label><div class="actions"><button>Enregistrer les modifications</button><a class="btn btn-light" href="/admin/?page=products">Annuler</a></div></form>';
        layout('Modifier article',$body,$user);exit;
    }

    if ($page === 'products') {
        $q=trim((string)($_GET['q']??''));$sql="SELECT p.id,p.name,p.base_price,p.currency,p.is_active,c.name AS category,(SELECT url FROM product_images WHERE product_id=p.id ORDER BY position,id LIMIT 1) AS image,(SELECT COUNT(*) FROM product_variants WHERE product_id=p.id) AS variants,COALESCE((SELECT SUM(stock_qty-reserved_qty) FROM product_variants WHERE product_id=p.id),0) AS stock FROM products p JOIN categories c ON c.id=p.category_id WHERE p.slug LIKE 'article-nadstore-%' OR p.id NOT IN (SELECT id FROM products WHERE slug LIKE 'article-nadstore-%')";$params=[];if($q!==''){$sql.=" AND (p.name ILIKE :q OR c.name ILIKE :q)";$params['q']='%'.$q.'%';}$sql.=' ORDER BY p.is_active DESC,p.id DESC';$stmt=$pdo->prepare($sql);$stmt->execute($params);$rows=$stmt->fetchAll();
        $trs='';foreach($rows as $r){$img=$r['image']?'<img src="'.h($r['image']).'" alt="">':'';$trs.='<tr><td><div class="product">'.$img.'<div><strong>'.h($r['name']).'</strong><div class="muted">#'.(int)$r['id'].'</div></div></div></td><td>'.h($r['category']).'</td><td>'.number_format((float)$r['base_price'],2).' USD</td><td>'.(int)$r['variants'].' variantes</td><td>'.(int)$r['stock'].'</td><td>'.($r['is_active']?'<span class="tag ok">Visible</span>':'<span class="tag warn">Masqué</span>').'</td><td><a class="btn btn-light" href="/admin/?page=edit&id='.(int)$r['id'].'">Modifier</a></td></tr>';}
        $body='<div class="top"><div><h1>Catalogue produits</h1><p class="muted">'.count($rows).' fiches · modifiez les informations et les stocks.</p></div></div><form class="panel" method="get"><input type="hidden" name="page" value="products"><div class="formgrid"><div><label>Rechercher un article</label><input name="q" value="'.h($q).'" placeholder="Nom ou catégorie"></div><div style="align-self:end"><button>Rechercher</button></div></div></form><div class="tablewrap" style="margin-top:16px"><table><thead><tr><th>Article</th><th>Catégorie</th><th>Prix</th><th>Variantes</th><th>Stock disponible</th><th>Statut</th><th>Action</th></tr></thead><tbody>'.$trs.'</tbody></table></div>';
        layout('Catalogue',$body,$user);exit;
    }

    $stats=$pdo->query("SELECT COUNT(*) FILTER (WHERE is_active) AS active,COUNT(*) FILTER (WHERE is_active AND base_price<=0) AS no_price,COUNT(*) FILTER (WHERE is_active AND NOT EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id=products.id)) AS no_variant,COUNT(*) FILTER (WHERE is_active AND NOT EXISTS(SELECT 1 FROM product_variants v WHERE v.product_id=products.id AND v.stock_qty>v.reserved_qty)) AS no_stock FROM products")->fetch();
    $recent=$pdo->query("SELECT p.id,p.name,p.base_price,p.is_active,c.name AS category,(SELECT url FROM product_images WHERE product_id=p.id ORDER BY position,id LIMIT 1) AS image FROM products p JOIN categories c ON c.id=p.category_id ORDER BY p.id DESC LIMIT 8")->fetchAll();
    $rows='';foreach($recent as $r){$rows.='<tr><td><div class="product"><img src="'.h($r['image']).'" alt=""><div><strong>'.h($r['name']).'</strong><div class="muted">'.h($r['category']).'</div></div></div></td><td>'.number_format((float)$r['base_price'],2).' USD</td><td>'.($r['is_active']?'<span class="tag ok">Visible</span>':'<span class="tag">Masqué</span>').'</td><td><a class="btn btn-light" href="/admin/?page=edit&id='.(int)$r['id'].'">Modifier</a></td></tr>';}
    $body='<div class="top"><div><h1>Tableau de bord</h1><p class="muted">Bonjour '.h($user['full_name']).', voici l’état de votre catalogue.</p></div><a class="btn" href="/admin/?page=products">Gérer les produits</a></div><div class="grid"><div class="stat"><b>'.(int)$stats['active'].'</b><span>Articles visibles</span></div><div class="stat"><b>'.(int)$stats['no_price'].'</b><span>Prix à compléter</span></div><div class="stat"><b>'.(int)$stats['no_variant'].'</b><span>Sans taille/couleur</span></div><div class="stat"><b>'.(int)$stats['no_stock'].'</b><span>Sans stock disponible</span></div></div><div class="notice" style="margin-top:18px">Pour publier un article prêt à la vente, renseignez son nom, sa catégorie, son prix, au moins une variante (taille/couleur) et le stock disponible.</div><h2 style="margin-top:28px">Articles récemment ajoutés</h2><div class="tablewrap"><table><thead><tr><th>Article</th><th>Prix</th><th>Statut</th><th></th></tr></thead><tbody>'.$rows.'</tbody></table></div>';
    layout('Tableau de bord',$body,$user);
} catch (Throwable $e) {
    http_response_code(500);
    echo '<!doctype html><html lang="fr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Administration indisponible</title><body style="font:16px system-ui;max-width:720px;margin:10vh auto;padding:20px"><h1>Administration temporairement indisponible</h1><p>'.h($e->getMessage()).'</p><p>Vérifiez la configuration de la base de données et les journaux Render.</p></body></html>';
}
