<?php

/**
 * 私人银行站点公共导航。各页面在输出 HTML 前设置 $bank_page_id，并在 <body> 内调用 bank_render_nav()。
 */
function bank_nav_items(): array
{
    return [
        [
            'id' => 'banks',
            'file' => 'banks.php',
            'label' => '总览',
            'title' => '私人银行 · 总览',
            'chain' => '-',
            'note' => '各版本入口与合约说明',
        ],
        [
            'id' => 'bank',
            'file' => 'bank.php',
            'label' => 'v1.1',
            'title' => '私人银行 v1.1.0',
            'chain' => 'BSC',
            'note' => '每周提取 · BTCBankTenWeek',
        ],
        [
            'id' => 'bankv2',
            'file' => 'bankv2.php',
            'label' => 'v1.2',
            'title' => '私人银行 v1.2.0',
            'chain' => 'BSC',
            'note' => '每周提取 v2',
        ],
        [
            'id' => 'bankv3',
            'file' => 'bankv3.php',
            'label' => 'v1.3',
            'title' => '私人银行 v1.3.0',
            'chain' => 'HyperEVM 等',
            'note' => '每周提取 + 多链切换',
        ],
        [
            'id' => 'bankv4-arb',
            'file' => 'bankv4-arb.php',
            'label' => 'v1.4 Arb',
            'title' => '私人银行 v1.4.0 Arbitrum',
            'chain' => 'Arbitrum',
            'note' => '每周提取 · USDC 等',
        ],
        [
            'id' => 'bankv4-x',
            'file' => 'bankv4-x.php',
            'label' => 'v1.4 X',
            'title' => '私人银行 v1.4.0 X Layer',
            'chain' => 'X Layer (196)',
            'note' => 'MainBankApp · 3 天定存',
        ],
    ];
}

function bank_active_page_id(): string
{
    global $bank_page_id;
    return isset($bank_page_id) ? (string) $bank_page_id : '';
}

function bank_render_nav(): void
{
    $active = bank_active_page_id();
    static $stylesPrinted = false;
    if (!$stylesPrinted) {
        $stylesPrinted = true;
        echo '<style>
.bank-top-nav {
    position: fixed; top: 0; left: 0; right: 0; z-index: 1000;
    display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px;
    padding: 8px 12px; background: #1e293b; color: #e2e8f0;
    font-family: system-ui, -apple-system, "Segoe UI", sans-serif; font-size: 14px;
    box-shadow: 0 1px 4px rgba(0,0,0,.25);
}
.bank-top-nav .bank-brand { font-weight: 600; margin-right: 8px; color: #fff; text-decoration: none; }
.bank-top-nav a.bank-tab {
    color: #cbd5e1; text-decoration: none; padding: 4px 10px; border-radius: 4px;
}
.bank-top-nav a.bank-tab:hover { background: #334155; color: #fff; }
.bank-top-nav a.bank-tab.is-active { background: #0ea5e9; color: #0f172a; font-weight: 600; }
body.has-bank-nav { padding-top: 46px; }
.bank-wallet-panel { top: 52px !important; }
.bank-hub { max-width: 720px; margin: 1rem auto; padding: 0 12px; font-family: system-ui, sans-serif; }
.bank-hub h1 { font-size: 1.5rem; }
.bank-hub-grid { display: grid; gap: 12px; }
.bank-hub-card {
    border: 1px solid #cbd5e1; border-radius: 8px; padding: 12px 14px; background: #f8fafc;
}
.bank-hub-card h2 { margin: 0 0 6px; font-size: 1.1rem; }
.bank-hub-card p { margin: 0 0 8px; color: #475569; font-size: 14px; }
.bank-hub-card a { color: #0369a1; font-weight: 600; }
</style>';
    }
    echo '<nav class="bank-top-nav" aria-label="私人银行导航">';
    echo '<a class="bank-brand" href="banks.php">私人银行</a>';
    foreach (bank_nav_items() as $item) {
        $label = htmlspecialchars($item['label'], ENT_QUOTES, 'UTF-8');
        $isActive = $active === $item['id'];
        if ($item['id'] === 'banks' && $isActive) {
            echo '<span class="bank-tab is-active">' . $label . '</span>';
            continue;
        }
        $cls = $isActive ? 'bank-tab is-active' : 'bank-tab';
        $href = htmlspecialchars($item['file'], ENT_QUOTES, 'UTF-8');
        echo '<a class="' . $cls . '" href="' . $href . '">' . $label . '</a>';
    }
    echo '</nav>';
    echo '<script>document.body.classList.add("has-bank-nav");</script>';
}