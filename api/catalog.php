<?php
declare(strict_types=1);
require __DIR__.'/db.php';

vora_require_public_access();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    vora_json(405, ['error' => 'Method not allowed.']);
}

function catalog_product(array $row): array {
    return [
        'id' => (int)$row['id'],
        'name' => $row['name'],
        'slug' => $row['slug'],
        'description' => $row['description'] ?? '',
        'category' => $row['category'],
        'price_minor' => (int)$row['price_minor'],
        'currency' => $row['currency'],
        'image_url' => $row['image_url'],
        'stock_quantity' => (int)$row['stock_quantity'],
        'store' => ['name' => $row['store_name'], 'slug' => $row['store_slug'], 'country' => $row['store_country']],
    ];
}

function catalog_store(array $row): array {
    return [
        'name' => $row['name'],
        'slug' => $row['slug'],
        'description' => $row['description'] ?? '',
        'country' => $row['country'],
        'product_count' => (int)($row['product_count'] ?? 0),
    ];
}

try {
    $db = vora_db();
    $type = vora_text($_GET['type'] ?? 'products', 30);
    $base = "SELECT p.id,p.name,p.slug,p.description,p.category,p.price_minor,p.currency,p.image_url,p.stock_quantity,
                    s.name AS store_name,s.slug AS store_slug,s.country AS store_country
             FROM commerce_products p JOIN commerce_stores s ON s.id=p.store_id
             WHERE p.status='published' AND s.status='active'";

    if ($type === 'product') {
        $slug = vora_text($_GET['slug'] ?? '', 190);
        $stmt = $db->prepare($base.' AND p.slug = ? LIMIT 1');
        $stmt->execute([$slug]);
        $product = $stmt->fetch();
        if (!$product) vora_json(404, ['error' => 'Product not found.']);
        vora_json(200, ['product' => catalog_product($product)]);
    }

    if ($type === 'store' || $type === 'stores') {
        $sql = "SELECT s.name,s.slug,s.description,s.country,COUNT(p.id) AS product_count
                FROM commerce_stores s LEFT JOIN commerce_products p ON p.store_id=s.id AND p.status='published'
                WHERE s.status='active'";
        $params = [];
        if ($type === 'store') {
            $sql .= ' AND s.slug = ?';
            $params[] = vora_text($_GET['slug'] ?? '', 160);
        }
        $sql .= ' GROUP BY s.id,s.name,s.slug,s.description,s.country ORDER BY s.name ASC';
        if ($type === 'store') $sql .= ' LIMIT 1';
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        if ($type === 'store') {
            $store = $stmt->fetch();
            if (!$store) vora_json(404, ['error' => 'Store not found.']);
            $result = catalog_store($store);
            $settingsStmt = $db->prepare('SELECT so.settings FROM seller_onboarding so JOIN seller_store_ownership o ON o.account_id=so.account_id JOIN commerce_stores s ON s.id=o.store_id WHERE s.slug=?');
            $settingsStmt->execute([vora_text($_GET['slug'] ?? '', 160)]);
            $raw = $settingsStmt->fetchColumn();
            $settings = $raw ? json_decode((string)$raw, true) : [];
            if (is_array($settings)) {
                $result['appearance'] = array_intersect_key($settings, array_flip(['look','headline','tagline','buttonText','bannerUrl','whatsapp','contactEmail','fontFamily','primaryColor','backgroundColor']));
            }
            vora_json(200, ['store' => $result]);
        }
        vora_json(200, ['stores' => array_map('catalog_store', $stmt->fetchAll())]);
    }

    if ($type !== 'products') vora_json(400, ['error' => 'Unknown catalog request.']);

    $where = '';
    $params = [];
    $storeSlug = vora_text($_GET['store'] ?? '', 160);
    $search = vora_text($_GET['search'] ?? '', 100);
    $category = vora_text($_GET['category'] ?? '', 100);
    if ($storeSlug !== '') {
        $where .= ' AND s.slug = ?';
        $params[] = $storeSlug;
    } else {
        $where .= ' AND p.marketplace_visible = 1';
    }
    if ($search !== '') {
        $where .= ' AND (p.name LIKE ? OR p.category LIKE ? OR s.name LIKE ?)';
        $term = '%'.$search.'%';
        array_push($params, $term, $term, $term);
    }
    if ($category !== '') {
        $where .= ' AND p.category = ?';
        $params[] = $category;
    }
    $offset = min(100000, max(0, (int)($_GET['offset'] ?? 0)));
    $stmt = $db->prepare($base.$where.' ORDER BY p.created_at DESC, p.id DESC LIMIT 49 OFFSET '.$offset);
    $stmt->execute($params);
    $products = $stmt->fetchAll();
    $hasMore = count($products) > 48;
    if ($hasMore) array_pop($products);
    $categorySql = "SELECT DISTINCT p.category FROM commerce_products p
        JOIN commerce_stores s ON s.id=p.store_id
        WHERE p.status='published' AND s.status='active'";
    $categoryStmt = $db->prepare($categorySql.($storeSlug !== '' ? ' AND s.slug = ?' : ' AND p.marketplace_visible=1').' ORDER BY p.category ASC');
    $categoryStmt->execute($storeSlug !== '' ? [$storeSlug] : []);
    $categories = $categoryStmt->fetchAll(PDO::FETCH_COLUMN);
    vora_json(200, ['products' => array_map('catalog_product', $products), 'categories' => $categories, 'has_more' => $hasMore]);
} catch (Throwable $e) {
    error_log('Vora Market catalog error: '.$e->getMessage());
    vora_json(503, ['error' => 'The marketplace is temporarily unavailable. Please try again.']);
}
