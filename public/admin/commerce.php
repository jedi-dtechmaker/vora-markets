<?php
declare(strict_types=1);
require_once __DIR__.'/../api/db.php';

// These helpers are called from the existing admin dashboard after sign-in.
function commerce_slug(string $value): string {
    $value = strtolower(trim($value));
    $value = preg_replace('/[^a-z0-9]+/', '-', $value) ?? '';
    return trim($value, '-');
}

function commerce_text(mixed $value, int $max): string {
    return substr(trim(is_string($value) ? $value : ''), 0, $max);
}

function commerce_price_minor(string $price): int {
    if (!preg_match('/^(\d{1,10})(?:\.(\d{1,2}))?$/', trim($price), $parts)) {
        throw new InvalidArgumentException('Enter a valid price, for example 2500.00.');
    }
    return ((int)$parts[1] * 100) + (int)str_pad($parts[2] ?? '', 2, '0');
}

function commerce_unique_product_slug(PDO $db, string $base, int $productId): string {
    $base = substr($base, 0, 180);
    $stmt = $db->prepare('SELECT id FROM commerce_products WHERE slug=? AND id<>? LIMIT 1');
    for ($number = 1; $number <= 10000; $number++) {
        $slug = $number === 1 ? $base : $base.'-'.$number;
        $stmt->execute([$slug, $productId]);
        if (!$stmt->fetchColumn()) return $slug;
    }
    throw new InvalidArgumentException('Enter a different product URL name.');
}

function commerce_handle(PDO $db, array $input): ?string {
    $action = $input['action'] ?? '';
    if ($action === 'set_waitlist') {
        $enabled = ($input['enabled'] ?? '') === '1';
        $stmt = $db->prepare('INSERT INTO platform_settings (setting_key,setting_value) VALUES (?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)');
        $stmt->execute(['waitlist_enabled', $enabled ? '1' : '0']);
        return $enabled ? 'The waitlist is now open.' : 'The waitlist is now closed. Existing signups have been kept.';
    }
    if ($action === 'save_store') {
        $id = max(0, (int)($input['store_id'] ?? 0));
        $name = commerce_text($input['name'] ?? '', 150);
        $slug = commerce_slug(commerce_text($input['slug'] ?? '', 160) ?: $name);
        $description = commerce_text($input['description'] ?? '', 5000);
        $country = commerce_text($input['country'] ?? '', 100);
        $status = ($input['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
        if ($name === '' || $slug === '' || $country === '') throw new InvalidArgumentException('Enter a store name, URL name, and country.');
        $values = [$name, $slug, $description, $country, $status];
        if ($id) {
            $stmt = $db->prepare('UPDATE commerce_stores SET name=?,slug=?,description=?,country=?,status=? WHERE id=?');
            $values[] = $id;
        } else {
            $stmt = $db->prepare('INSERT INTO commerce_stores (name,slug,description,country,status) VALUES (?,?,?,?,?)');
        }
        $stmt->execute($values);
        return $id ? 'Store updated.' : 'Store added.';
    }
    if ($action === 'save_product') {
        $id = max(0, (int)($input['product_id'] ?? 0));
        $storeId = max(0, (int)($input['store_id'] ?? 0));
        $name = commerce_text($input['name'] ?? '', 180);
        $requestedSlug = commerce_text($input['slug'] ?? '', 190);
        $slug = commerce_slug($requestedSlug ?: $name);
        $description = commerce_text($input['description'] ?? '', 10000);
        $category = commerce_text($input['category'] ?? '', 100);
        $price = commerce_price_minor(commerce_text($input['price'] ?? '', 20));
        $currency = strtoupper(trim(is_string($input['currency'] ?? null) ? $input['currency'] : ''));
        $image = commerce_text($input['image_url'] ?? '', 2048);
        $stockText = commerce_text($input['stock_quantity'] ?? '', 10);
        $stock = (int)$stockText;
        $status = ($input['status'] ?? '') === 'published' ? 'published' : 'draft';
        $visible = !empty($input['marketplace_visible']) ? 1 : 0;
        if (!$storeId || $name === '' || $slug === '' || $category === '') throw new InvalidArgumentException('Select a store and enter a product name, URL name, and category.');
        if (!preg_match('/^[A-Z]{3}$/', $currency)) throw new InvalidArgumentException('Select a supported currency.');
        if ($currency !== 'NGN') {
            // Existing listings keep their original currency until an admin
            // explicitly changes their price; never convert amounts silently.
            if (!in_array($currency, ['GHS','KES','ZAR','USD','GBP','EUR'], true)) throw new InvalidArgumentException('New product prices must be in Nigerian naira (NGN).');
            $existing = $db->prepare('SELECT currency FROM commerce_products WHERE id=?');
            $existing->execute([$id]);
            if (!$id || $existing->fetchColumn() !== $currency) throw new InvalidArgumentException('New product prices must be in Nigerian naira (NGN).');
        }
        if (!preg_match('/^\d{1,9}$/', $stockText)) throw new InvalidArgumentException('Enter a valid stock quantity.');
        if ($image !== '' && !vora_valid_image_reference($image)) throw new InvalidArgumentException('Enter a valid product image URL.');
        if ($requestedSlug === '') $slug = commerce_unique_product_slug($db, $slug, $id);
        $stmt = $db->prepare('SELECT COUNT(*) FROM commerce_stores WHERE id=?');
        $stmt->execute([$storeId]);
        if (!(int)$stmt->fetchColumn()) throw new InvalidArgumentException('Select an existing store.');
        $values = [$storeId, $name, $slug, $description, $category, $price, $currency, $image ?: null, $stock, $status, $visible];
        if ($id) {
            $stmt = $db->prepare('UPDATE commerce_products SET store_id=?,name=?,slug=?,description=?,category=?,price_minor=?,currency=?,image_url=?,stock_quantity=?,status=?,marketplace_visible=? WHERE id=?');
            $values[] = $id;
        } else {
            $stmt = $db->prepare('INSERT INTO commerce_products (store_id,name,slug,description,category,price_minor,currency,image_url,stock_quantity,status,marketplace_visible) VALUES (?,?,?,?,?,?,?,?,?,?,?)');
        }
        $stmt->execute($values);
        return $id ? 'Product updated.' : 'Product added.';
    }
    return null;
}

function commerce_data(PDO $db): array {
    $stmt = $db->prepare('SELECT setting_value FROM platform_settings WHERE setting_key=?');
    $stmt->execute(['waitlist_enabled']);
    return [
        'waitlist_enabled' => $stmt->fetchColumn() === '1',
        'stores' => $db->query('SELECT * FROM commerce_stores ORDER BY name ASC')->fetchAll(),
        'products' => $db->query('SELECT p.*,s.name AS store_name FROM commerce_products p JOIN commerce_stores s ON s.id=p.store_id ORDER BY p.updated_at DESC,p.id DESC LIMIT 200')->fetchAll(),
    ];
}

function commerce_render(array $data, string $csrf, string $message, string $page): void {
    $editStoreId = max(0, (int)($_GET['edit_store'] ?? 0));
    $editProductId = max(0, (int)($_GET['edit_product'] ?? 0));
    $editStore = null; $editProduct = null;
    foreach ($data['stores'] as $store) if ((int)$store['id'] === $editStoreId) $editStore = $store;
    foreach ($data['products'] as $product) if ((int)$product['id'] === $editProductId) $editProduct = $product;
    ?>
    <?php if ($message): ?><div class="commerce-success" role="status"><?=h($message)?></div><?php endif; ?>
    <?php if ($page === 'waitlist'): ?><section class="card commerce-settings" id="settings">
      <div><span class="commerce-label">PLATFORM SETTINGS</span><h2>Waitlist</h2><p class="muted">When open, visitors can only access the home page and join the waitlist. Signed-in admins can access the full site. Existing signups stay in your dashboard.</p><strong class="commerce-badge <?=$data['waitlist_enabled'] ? 'is-on' : ''?>"><?=$data['waitlist_enabled'] ? 'Open' : 'Closed'?></strong></div>
      <form method="post"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="set_waitlist"><input type="hidden" name="enabled" value="<?=$data['waitlist_enabled'] ? '0' : '1'?>"><button class="button" type="submit"><?=$data['waitlist_enabled'] ? 'Close waitlist' : 'Open waitlist'?></button></form>
    </section>
    <?php endif; ?>
    <?php if (in_array($page, ['stores', 'products'], true)): ?><section class="commerce-catalog" id="catalog">
      <div class="commerce-heading"><div><span class="commerce-label">YOUR MARKETPLACE</span><h2><?=$page === 'stores' ? 'Manage stores' : 'Manage products'?></h2><p class="muted">Manage the catalog shown in the marketplace and individual stores.</p></div><a href="/marketplace" class="commerce-link">View marketplace ↗</a></div>
      <div class="commerce-forms">
        <?php if ($page === 'stores'): ?><section class="card"><h3><?=$editStore ? 'Edit store' : 'Add a store'?></h3>
          <form method="post" class="commerce-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="save_store"><input type="hidden" name="store_id" value="<?=h((string)($editStore['id'] ?? ''))?>">
            <label>Store name<input name="name" maxlength="150" required value="<?=h((string)($editStore['name'] ?? ''))?>"></label>
            <label>Store URL name <span>(leave empty to use the name)</span><input name="slug" maxlength="160" value="<?=h((string)($editStore['slug'] ?? ''))?>" placeholder="e.g. amina-designs"></label>
            <label>Country<input name="country" maxlength="100" required value="<?=h((string)($editStore['country'] ?? ''))?>"></label>
            <label>About the store<textarea name="description" rows="3" maxlength="5000"><?=h((string)($editStore['description'] ?? ''))?></textarea></label>
            <label>Status<select name="status"><option value="active" <?=($editStore['status'] ?? 'active') === 'active' ? 'selected' : ''?>>Active</option><option value="inactive" <?=($editStore['status'] ?? '') === 'inactive' ? 'selected' : ''?>>Inactive</option></select></label>
            <div class="commerce-actions"><button class="button" type="submit"><?=$editStore ? 'Save store' : 'Add store'?></button><?php if ($editStore): ?><a href="/admin/?page=stores#catalog">Cancel</a><?php endif; ?></div>
          </form>
        </section>
        <?php endif; ?>
        <?php if ($page === 'products'): ?><section class="card"><h3><?=$editProduct ? 'Edit product' : 'Add a product'?></h3>
          <?php if (!$data['stores']): ?><p class="muted">Add a store first, then add its products.</p><?php else: ?>
          <form method="post" class="commerce-form"><input type="hidden" name="csrf" value="<?=h($csrf)?>"><input type="hidden" name="action" value="save_product"><input type="hidden" name="product_id" value="<?=h((string)($editProduct['id'] ?? ''))?>">
            <label>Store<select name="store_id" required><option value="">Select a store</option><?php foreach ($data['stores'] as $store): ?><option value="<?=h((string)$store['id'])?>" <?=(int)($editProduct['store_id'] ?? 0) === (int)$store['id'] ? 'selected' : ''?>><?=h($store['name'])?></option><?php endforeach; ?></select></label>
            <label>Product name<input name="name" maxlength="180" required value="<?=h((string)($editProduct['name'] ?? ''))?>"></label>
            <label>Product URL name <span>(leave empty to use the name)</span><input name="slug" maxlength="190" value="<?=h((string)($editProduct['slug'] ?? ''))?>" placeholder="e.g. cotton-shirt"></label>
            <label>Category<input name="category" maxlength="100" required value="<?=h((string)($editProduct['category'] ?? ''))?>" placeholder="e.g. Fashion"></label>
            <div class="commerce-form-row"><label>Price<input name="price" inputmode="decimal" required value="<?=h($editProduct ? number_format((int)$editProduct['price_minor'] / 100, 2, '.', '') : '')?>" placeholder="0.00"></label><label>Currency<select name="currency" required><option value="NGN" <?=($editProduct['currency'] ?? 'NGN') === 'NGN' ? 'selected' : ''?>>NGN · Nigerian naira</option><?php if ($editProduct && $editProduct['currency'] !== 'NGN'): ?><option value="<?=h($editProduct['currency'])?>" selected><?=h($editProduct['currency'])?> · existing price</option><?php endif; ?></select></label></div>
            <?php if ($editProduct && $editProduct['currency'] !== 'NGN'): ?><p class="muted commerce-currency-note">If you change the currency, enter the new price; amounts are not converted automatically.</p><?php endif; ?>
            <label>Stock quantity<input name="stock_quantity" type="number" min="0" max="999999999" required value="<?=h((string)($editProduct['stock_quantity'] ?? '0'))?>"></label>
            <label>Product image URL <span>(optional)</span><input name="image_url" type="text" maxlength="2048" value="<?=h((string)($editProduct['image_url'] ?? ''))?>" placeholder="https://..."></label>
            <label>Description<textarea name="description" rows="3" maxlength="10000"><?=h((string)($editProduct['description'] ?? ''))?></textarea></label>
            <label>Status<select name="status"><option value="draft" <?=($editProduct['status'] ?? 'draft') === 'draft' ? 'selected' : ''?>>Draft</option><option value="published" <?=($editProduct['status'] ?? '') === 'published' ? 'selected' : ''?>>Published</option></select></label>
            <label class="commerce-check"><input type="checkbox" name="marketplace_visible" value="1" <?=($editProduct === null || !empty($editProduct['marketplace_visible'])) ? 'checked' : ''?>> Show in the shared marketplace</label>
            <div class="commerce-actions"><button class="button" type="submit"><?=$editProduct ? 'Save product' : 'Add product'?></button><?php if ($editProduct): ?><a href="/admin/?page=products#catalog">Cancel</a><?php endif; ?></div>
          </form><?php endif; ?>
        </section>
      <?php endif; ?></div>
      <div class="commerce-tables">
        <?php if ($page === 'stores'): ?><section class="card"><h3>Stores</h3><div class="table-wrap"><table><thead><tr><th>Name</th><th>Country</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($data['stores'] as $store): ?><tr><td><?=h($store['name'])?></td><td><?=h($store['country'])?></td><td><?=h(ucfirst($store['status']))?></td><td><a href="?page=stores&amp;edit_store=<?=h((string)$store['id'])?>#catalog">Edit</a></td></tr><?php endforeach; ?></tbody></table><?php if (!$data['stores']): ?><p class="empty">No stores added yet.</p><?php endif; ?></div></section>
        <?php endif; ?>
        <?php if ($page === 'products'): ?><section class="card"><h3>Products</h3><div class="table-wrap"><table><thead><tr><th>Product</th><th>Store</th><th>Price</th><th>Stock</th><th>Status</th><th></th></tr></thead><tbody><?php foreach ($data['products'] as $product): ?><tr><td><?=h($product['name'])?></td><td><?=h($product['store_name'])?></td><td><?=h($product['currency'])?> <?=number_format((int)$product['price_minor'] / 100, 2)?></td><td><?=number_format((int)$product['stock_quantity'])?></td><td><?=h(ucfirst($product['status']))?></td><td><a href="?page=products&amp;edit_product=<?=h((string)$product['id'])?>#catalog">Edit</a></td></tr><?php endforeach; ?></tbody></table><?php if (!$data['products']): ?><p class="empty">No products added yet.</p><?php endif; ?></div></section>
      <?php endif; ?></div>
    </section><?php endif; ?>
    <?php
}
