<?php

require_once __DIR__ . '/includes/bank_common.php';
$bank_page_id = 'banks';

?>
<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <title>私人银行 · 总览</title>
</head>
<body>
<?php bank_render_nav(); ?>
<div class="bank-hub">
    <h1>私人银行 · 总览</h1>
    <p>选择链与合约版本进入对应页面（MetaMask + ethers.js）。</p>
    <div class="bank-hub-grid">
        <?php foreach (bank_nav_items() as $item): ?>
            <?php if ($item['id'] === 'banks') {
                continue;
            } ?>
            <article class="bank-hub-card">
                <h2><?= htmlspecialchars($item['title'], ENT_QUOTES, 'UTF-8') ?></h2>
                <p><strong>链：</strong><?= htmlspecialchars($item['chain'], ENT_QUOTES, 'UTF-8') ?></p>
                <p><?= htmlspecialchars($item['note'], ENT_QUOTES, 'UTF-8') ?></p>
                <a href="<?= htmlspecialchars($item['file'], ENT_QUOTES, 'UTF-8') ?>">进入 <?= htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8') ?> →</a>
            </article>
        <?php endforeach; ?>
    </div>
</div>
</body>
</html>