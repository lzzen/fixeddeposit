<?php

const XLAYER_RPC = 'https://rpc.xlayer.tech';
const BANK_ADDRESS = '0xD7349e91868Ce73401b584000f04fcc087296DdB';
const OWNER_ADDRESS = '0x31F19aE6248dd80E2C6d2eB26552D5AA089F10d5';
const EXPLORER_CONTRACT = 'https://www.okx.com/web3/explorer/xlayer/address/' . BANK_ADDRESS;

function rpc_post($url, $body)
{
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, true);
    $res = curl_exec($ch);
    if ($res === false) {
        curl_close($ch);
        return null;
    }
    curl_close($ch);
    return json_decode($res);
}

function hex_wei_to_okb($hexWith0x)
{
    $hex = strtolower(ltrim(substr($hexWith0x, 2), '0'));
    if ($hex === '') {
        return '0.000000';
    }
    if (!function_exists('bcadd')) {
        return null;
    }
    $wei = '0';
    $len = strlen($hex);
    for ($i = 0; $i < $len; $i++) {
        $wei = bcmul($wei, '16', 0);
        $wei = bcadd($wei, (string)hexdec($hex[$i]), 0);
    }
    $scale = bcpow('10', '18', 0);
    $whole = bcdiv($wei, $scale, 0);
    $rem = bcmod($wei, $scale);
    $frac6 = bcdiv($rem, bcpow('10', '12', 0), 0);
    return $whole . '.' . str_pad($frac6, 6, '0', STR_PAD_LEFT);
}

function get_native_balance_okb($address)
{
    $payload = json_encode([
        'jsonrpc' => '2.0',
        'method' => 'eth_getBalance',
        'params' => [$address, 'latest'],
        'id' => 1,
    ]);
    $resp = rpc_post(XLAYER_RPC, $payload);
    if (!$resp || !isset($resp->result)) {
        return null;
    }
    return hex_wei_to_okb($resp->result);
}

function http_get_text($url, $timeout = 5)
{
    if (function_exists('curl_init')) {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $timeout);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, 0);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 fixeddeposit-bankv4-x');
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Accept: application/json']);
        $res = curl_exec($ch);
        curl_close($ch);
        if ($res !== false && $res !== '') {
            return $res;
        }
    }
    $ctx = stream_context_create([
        'http' => [
            'timeout' => $timeout,
            'header' => "Accept: application/json\r\nUser-Agent: fixeddeposit-bankv4-x\r\n",
        ],
        'ssl' => [
            'verify_peer' => false,
            'verify_peer_name' => false,
        ],
    ]);
    $fallback = @file_get_contents($url, false, $ctx);
    return $fallback !== false ? $fallback : null;
}

/** @return array{price: float, source: string}|null */
function get_okb_usd_price_okx()
{
    $raw = http_get_text('https://www.okx.com/api/v5/market/ticker?instId=OKB-USDT');
    if ($raw === null) {
        return null;
    }
    $json = json_decode($raw);
    if (!$json || ($json->code ?? '') !== '0' || empty($json->data[0]->last)) {
        return null;
    }
    $price = (float) $json->data[0]->last;
    if ($price <= 0) {
        return null;
    }
    return ['price' => $price, 'source' => 'OKX OKB-USDT'];
}

/** @return array{price: float, source: string}|null */
function get_okb_usd_price_binance()
{
    $raw = http_get_text('https://api.binance.com/api/v3/ticker/price?symbol=OKBUSDT');
    if ($raw === null) {
        return null;
    }
    $json = json_decode($raw);
    if (!$json || !isset($json->price)) {
        return null;
    }
    $price = (float) $json->price;
    if ($price <= 0) {
        return null;
    }
    return ['price' => $price, 'source' => 'Binance OKBUSDT'];
}

/** @return array{price: float, source: string}|null */
function get_okb_usd_price_coingecko()
{
    $raw = http_get_text('https://api.coingecko.com/api/v3/simple/price?ids=okb&vs_currencies=usd');
    if ($raw === null) {
        return null;
    }
    $json = json_decode($raw);
    if (!$json || !isset($json->okb->usd)) {
        return null;
    }
    $price = (float) $json->okb->usd;
    if ($price <= 0) {
        return null;
    }
    return ['price' => $price, 'source' => 'CoinGecko'];
}

/** @return array{price: float, source: string}|null */
function get_okb_usd_price_cryptocompare()
{
    $raw = http_get_text('https://min-api.cryptocompare.com/data/price?fsym=OKB&tsyms=USD');
    if ($raw === null) {
        return null;
    }
    $json = json_decode($raw);
    if (!$json || !isset($json->USD)) {
        return null;
    }
    $price = (float) $json->USD;
    if ($price <= 0) {
        return null;
    }
    return ['price' => $price, 'source' => 'CryptoCompare'];
}

/** @return array{price: float, source: string}|null */
function get_okb_usd_price()
{
    foreach ([
        'get_okb_usd_price_okx',
        'get_okb_usd_price_binance',
        'get_okb_usd_price_coingecko',
        'get_okb_usd_price_cryptocompare',
    ] as $fn) {
        $info = $fn();
        if ($info !== null) {
            return $info;
        }
    }
    return null;
}

function format_balance_usd($balance, ?array $priceInfo)
{
    if ($priceInfo === null) {
        return '-';
    }
    if (function_exists('bcmul')) {
        $usd = bcmul((string) $balance, (string) $priceInfo['price'], 4);
        return number_format((float) $usd, 2, '.', '');
    }
    return number_format((float) $balance * $priceInfo['price'], 2, '.', '');
}

$address = BANK_ADDRESS;
$okbBalance = get_native_balance_okb($address);
if ($okbBalance === null) {
    $okbBalance = '0';
}
$okbPriceInfo = get_okb_usd_price();
$okbUsdValue = format_balance_usd($okbBalance, $okbPriceInfo);

function render_okb_row($balance, $usdValue, $explorerUrl, ?array $priceInfo = null)
{
    $tkaddr = '0x0000000000000000000000000000000000000000';
    $usdCell = htmlspecialchars($usdValue, ENT_QUOTES, 'UTF-8');
    $title = '';
    if ($priceInfo !== null) {
        $title = sprintf('OKB≈$%s（%s）', number_format($priceInfo['price'], 4, '.', ''), $priceInfo['source']);
    }
    $usdCell = '<span class="okb-usd-cell" title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '">' . $usdCell . '</span>';
    $row = [
        '合约地址' => $tkaddr,
        '币种' => 'OKB',
        '余额' => $balance,
        '市值(USD)' => $usdCell,
        '提取时间' => '<button data-token="' . $tkaddr . '" class="btn_query_tiqu">QUERY</button> <span></span>',
        '本站提取' => '<button data-iseth="1" data-token="' . $tkaddr . '" class="btn_query_tiqu_2">提现</button> <span></span>',
        '操作' => '<a href="' . htmlspecialchars($explorerUrl) . '#readContract" target="btcbank" rel="noopener">查看合约</a>',
    ];
    $html = '<table>';
    $html .= '<tr><th>' . implode('</th><th>', array_keys($row)) . '</th></tr>';
    $html .= '<tr><td>' . implode('</td><td>', array_values($row)) . '</td></tr>';
    $html .= '</table>';
    return $html;
}

require_once __DIR__ . '/includes/bank_common.php';
$bank_page_id = 'bankv4-x';

?>
<html>

<head>
    <script src="jquery.min.js"></script>
    <script src="ethers.umd.min.js" type="application/javascript"></script>
    <title>私人银行v1.4.0 X Layer</title>
    <style>
        .bank-page-title {
            position: relative;
            z-index: 5;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .copy-contract {
            position: relative;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            padding: 0;
            border: 1px solid #cbd5e1;
            border-radius: 6px;
            background: #f8fafc;
            color: #334155;
            cursor: pointer;
        }
        .copy-contract:hover,
        .copy-contract:focus-visible {
            background: #e2e8f0;
            color: #0f172a;
            outline: none;
        }
        .copy-contract-tip {
            display: none;
            position: absolute;
            right: 0;
            top: calc(100% + 8px);
            padding: 4px 8px;
            background: #0f172a;
            color: #fff;
            font-size: 12px;
            font-weight: 500;
            line-height: 1.4;
            font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
            white-space: nowrap;
            border-radius: 4px;
            z-index: 20;
            pointer-events: none;
        }
        .copy-contract:hover .copy-contract-tip,
        .copy-contract:focus-visible .copy-contract-tip {
            display: block;
        }
        .copy-toast {
            font-size: 13px;
            font-weight: 600;
            color: #047857;
            opacity: 0;
        }
        .copy-toast.is-visible {
            opacity: 1;
        }
    </style>
</head>

<body>
<?php bank_render_nav(); ?>
    <h1 class="bank-page-title">
        私人银行v1.4.0 X Layer
        <button type="button" class="copy-contract" id="copy-contract" data-address="<?= htmlspecialchars(BANK_ADDRESS, ENT_QUOTES, 'UTF-8') ?>" aria-label="复制合约地址" aria-describedby="copy-contract-tip">
            <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true">
                <rect x="8" y="8" width="12" height="12" rx="2" fill="none" stroke="currentColor" stroke-width="2"></rect>
                <path d="M6 16H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h9a2 2 0 0 1 2 2v1" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"></path>
            </svg>
            <span class="copy-contract-tip" id="copy-contract-tip" role="tooltip"><?= htmlspecialchars(BANK_ADDRESS, ENT_QUOTES, 'UTF-8') ?></span>
        </button>
        <span class="copy-toast" id="copy-toast" aria-live="polite"></span>
    </h1>
    <script>
        (function () {
            var button = document.getElementById('copy-contract');
            var toast = document.getElementById('copy-toast');
            var hideTimer = null;
            if (!button || !toast) return;

            function showToast(message) {
                toast.textContent = message;
                toast.classList.add('is-visible');
                if (hideTimer) clearTimeout(hideTimer);
                hideTimer = setTimeout(function () {
                    toast.classList.remove('is-visible');
                }, 2400);
            }

            function copyWithFallback(address) {
                var input = document.createElement('textarea');
                input.value = address;
                input.setAttribute('readonly', '');
                input.style.position = 'fixed';
                input.style.left = '-9999px';
                document.body.appendChild(input);
                input.select();
                var ok = document.execCommand('copy');
                document.body.removeChild(input);
                if (!ok) throw new Error('copy failed');
            }

            button.addEventListener('click', function () {
                var address = button.getAttribute('data-address') || '';
                var done = function () { showToast('已复制'); };
                var fail = function () { showToast('复制失败'); };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(address).then(done, function () {
                        try { copyWithFallback(address); done(); } catch (err) { fail(); }
                    });
                    return;
                }
                try { copyWithFallback(address); done(); } catch (err) { fail(); }
            });
        })();
    </script>
    <p>MainBankApp · 链 ID 196 · 原生币锁定 3 天后 owner 可提取全部 OKB。</p>
    <p id="okb-price-hint"
       data-balance="<?= htmlspecialchars($okbBalance, ENT_QUOTES, 'UTF-8') ?>"
       data-needs-client="<?= $okbPriceInfo === null ? '1' : '0' ?>"
       style="color:<?= $okbPriceInfo === null ? '#b45309' : '#64748b' ?>;font-size:14px;">
        <?php if ($okbPriceInfo !== null): ?>
            OKB 参考价：$<?= number_format($okbPriceInfo['price'], 4, '.', '') ?>
            （<?= htmlspecialchars($okbPriceInfo['source'], ENT_QUOTES, 'UTF-8') ?>，免费公开行情）
        <?php else: ?>
            正在从 OKX / Binance / CoinGecko 获取 OKB 价格…
        <?php endif; ?>
    </p>

    <?php echo render_okb_row($okbBalance, $okbUsdValue, EXPLORER_CONTRACT, $okbPriceInfo); ?>

    <div class="bank-wallet-panel" style="position:fixed;top:5px;right:10px;text-align:right;">
        <div style="margin:5px 0 5px 0;">Account : <span id="wallet_address" style="cursor:pointer;">点击连接</span></div>
        <div>
            Network: <span id="network_name">未连接</span>
            <select id="network_select" style="padding:5px 10px;cursor:pointer;">
                <option value="">选择网络</option>
                <option value="196" selected>X Layer</option>
                <option value="1">Ethereum Mainnet</option>
                <option value="11155111">Sepolia Testnet</option>
                <option value="56">BSC Mainnet</option>
                <option value="137">Polygon</option>
                <option value="42161">Arbitrum</option>
                <option value="10">Optimism</option>
                <option value="43114">Avalanche</option>
                <option value="250">Fantom</option>
            </select>
        </div>
    </div>

    <div style="position:fixed;bottom:10px;text-align:center;width:100%;color:#ccc;font-size:8px">
        <b>Bank Contract:</b> <?=$address?>
        &nbsp;|&nbsp; <b>Owner:</b> <?=OWNER_ADDRESS?>
    </div>

    <script>
        const TARGET_CHAIN_ID = 196;
        const NATIVE_ASSET = '0x0000000000000000000000000000000000000000';

        var provider = null;
        var readProvider = new ethers.providers.JsonRpcProvider('<?=XLAYER_RPC?>');

        var Abi = [
            'function owner() view returns (address)',
            'function unlockTime(address asset) view returns (uint64)',
            'function withdrawNative(address payable to, uint256 amount)',
            'function NATIVE() view returns (address)'
        ];

        var BANK_ADDRESS = '<?=$address?>';

        function formatLeft(unlockAt, now) {
            if (unlockAt <= now) {
                return '能';
            }
            let lefttime = unlockAt - now;
            return Math.floor(lefttime / 86400) + '天' +
                Math.floor(lefttime % 86400 / 3600) + '小时' +
                Math.floor(lefttime % 86400 % 3600 / 60) + '分钟';
        }

        async function connectToMetamask() {
            const web3Provider = new ethers.providers.Web3Provider(window.ethereum, 'any');
            await web3Provider.send('eth_requestAccounts', []);
            const signer = web3Provider.getSigner();
            const addr = await signer.getAddress();
            $('#wallet_address').text(addr);
            provider = web3Provider;
            const network = await web3Provider.getNetwork();
            updateNetworkDisplay(network);
        }

        function updateNetworkDisplay(network) {
            const networkNames = {
                1: 'Ethereum Mainnet',
                11155111: 'Sepolia Testnet',
                56: 'BSC Mainnet',
                97: 'BSC Testnet',
                137: 'Polygon',
                196: 'X Layer',
                42161: 'Arbitrum',
                10: 'Optimism',
                43114: 'Avalanche',
                250: 'Fantom'
            };
            const name = networkNames[network.chainId] || `Chain ID: ${network.chainId}`;
            $('#network_name').text(name);
        }

        async function ensureXLayer() {
            const p = provider || new ethers.providers.Web3Provider(window.ethereum);
            const network = await p.getNetwork();
            if (network.chainId !== TARGET_CHAIN_ID) {
                alert('请切换到 X Layer（链 ID 196）');
                return false;
            }
            return true;
        }

        async function switchToNetwork(chainId) {
            try {
                await window.ethereum.request({
                    method: 'wallet_switchEthereumChain',
                    params: [{ chainId: '0x' + chainId.toString(16) }],
                });
            } catch (switchError) {
                if (switchError.code === 4902) {
                    const chainConfigs = {
                        196: {
                            chainId: '0xc4',
                            chainName: 'X Layer',
                            nativeCurrency: { name: 'OKB', symbol: 'OKB', decimals: 18 },
                            rpcUrls: ['<?=XLAYER_RPC?>'],
                            blockExplorerUrls: ['https://www.okx.com/web3/explorer/xlayer']
                        },
                        56: {
                            chainId: '0x38',
                            chainName: 'Binance Smart Chain',
                            nativeCurrency: { name: 'BNB', symbol: 'BNB', decimals: 18 },
                            rpcUrls: ['https://bsc-dataseed.binance.org'],
                            blockExplorerUrls: ['https://bscscan.com']
                        },
                        137: {
                            chainId: '0x89',
                            chainName: 'Polygon',
                            nativeCurrency: { name: 'MATIC', symbol: 'MATIC', decimals: 18 },
                            rpcUrls: ['https://polygon-rpc.com'],
                            blockExplorerUrls: ['https://polygonscan.com']
                        },
                        42161: {
                            chainId: '0xa4b1',
                            chainName: 'Arbitrum One',
                            nativeCurrency: { name: 'ETH', symbol: 'ETH', decimals: 18 },
                            rpcUrls: ['https://arb1.arbitrum.io/rpc'],
                            blockExplorerUrls: ['https://arbiscan.io']
                        },
                        10: {
                            chainId: '0xa',
                            chainName: 'Optimism',
                            nativeCurrency: { name: 'ETH', symbol: 'ETH', decimals: 18 },
                            rpcUrls: ['https://mainnet.optimism.io'],
                            blockExplorerUrls: ['https://optimistic.etherscan.io']
                        },
                        43114: {
                            chainId: '0xa86a',
                            chainName: 'Avalanche',
                            nativeCurrency: { name: 'AVAX', symbol: 'AVAX', decimals: 18 },
                            rpcUrls: ['https://api.avax.network/ext/bc/C/rpc'],
                            blockExplorerUrls: ['https://snowtrace.io']
                        },
                        250: {
                            chainId: '0xfa',
                            chainName: 'Fantom Opera',
                            nativeCurrency: { name: 'FTM', symbol: 'FTM', decimals: 18 },
                            rpcUrls: ['https://rpc.ftm.tools'],
                            blockExplorerUrls: ['https://ftmscan.com']
                        }
                    };
                    if (chainConfigs[chainId]) {
                        await window.ethereum.request({
                            method: 'wallet_addEthereumChain',
                            params: [chainConfigs[chainId]],
                        });
                    }
                } else {
                    console.error('Failed to switch network:', switchError);
                }
            }
        }

        async function fetchOkbUsdPriceClient() {
            const endpoints = [
                {
                    source: 'OKX OKB-USDT',
                    url: 'https://www.okx.com/api/v5/market/ticker?instId=OKB-USDT',
                    pick: (j) => (j.code === '0' && j.data && j.data[0] ? parseFloat(j.data[0].last) : null),
                },
                {
                    source: 'Binance OKBUSDT',
                    url: 'https://api.binance.com/api/v3/ticker/price?symbol=OKBUSDT',
                    pick: (j) => (j.price ? parseFloat(j.price) : null),
                },
                {
                    source: 'CoinGecko',
                    url: 'https://api.coingecko.com/api/v3/simple/price?ids=okb&vs_currencies=usd',
                    pick: (j) => (j.okb && j.okb.usd ? parseFloat(j.okb.usd) : null),
                },
                {
                    source: 'CryptoCompare',
                    url: 'https://min-api.cryptocompare.com/data/price?fsym=OKB&tsyms=USD',
                    pick: (j) => (j.USD ? parseFloat(j.USD) : null),
                },
            ];
            for (const ep of endpoints) {
                try {
                    const r = await fetch(ep.url, { cache: 'no-store' });
                    if (!r.ok) {
                        continue;
                    }
                    const j = await r.json();
                    const price = ep.pick(j);
                    if (price && price > 0) {
                        return { price, source: ep.source };
                    }
                } catch (e) {
                    console.warn(ep.source, e);
                }
            }
            return null;
        }

        function applyOkbUsdPrice(info) {
            const balance = parseFloat($('#okb-price-hint').attr('data-balance') || '0');
            const usd = balance * info.price;
            $('.okb-usd-cell').text(usd.toFixed(2)).attr(
                'title',
                'OKB≈$' + info.price.toFixed(4) + '（' + info.source + '）'
            );
            $('#okb-price-hint').css('color', '#64748b').html(
                'OKB 参考价：$' + info.price.toFixed(4) +
                '（' + info.source + '，免费公开行情）'
            );
        }

        async function refreshOkbMarketIfNeeded() {
            const hint = $('#okb-price-hint');
            const needs = hint.attr('data-needs-client') === '1';
            const usdEmpty = $('.okb-usd-cell').text().trim() === '-';
            if (!needs && !usdEmpty) {
                return;
            }
            const info = await fetchOkbUsdPriceClient();
            if (info) {
                applyOkbUsdPrice(info);
            } else if (needs) {
                hint.css('color', '#b45309').text(
                    '未能获取 OKB 美元价（浏览器已尝试 OKX / Binance / CoinGecko / CryptoCompare）'
                );
            }
        }

        $(function () {
            refreshOkbMarketIfNeeded();

            if (typeof window.ethereum !== 'undefined') {
                connectToMetamask();
            } else {
                $('#network_name').text('请安装 MetaMask（只读余额已用 RPC 加载）');
            }

            $('#wallet_address').on('click', function () {
                if (!window.ethereum) {
                    alert('请先安装 MetaMask 浏览器扩展');
                    return false;
                }
                connectToMetamask();
            });

            $('#network_select').on('change', function () {
                const chainId = parseInt($(this).val(), 10);
                if (!chainId) {
                    return;
                }
                if (!window.ethereum) {
                    alert('请先安装 MetaMask 浏览器扩展');
                    return false;
                }
                switchToNetwork(chainId);
            });

            if (window.ethereum) {
                window.ethereum.on('chainChanged', async () => {
                    location.reload();
                });
            }

            $('.btn_query_tiqu').click(function () {
                const $btn = $(this);
                const tokenAddr = $btn.attr('data-token');
                const vault = new ethers.Contract(BANK_ADDRESS, Abi, readProvider);
                vault.unlockTime(tokenAddr).then((unlockAt) => {
                    const ts = unlockAt.toNumber();
                    const now = Math.floor(Date.now() / 1000);
                    if (ts === 0) {
                        $btn.next('span').text('未存入');
                    } else {
                        $btn.next('span').text(formatLeft(ts, now));
                    }
                }).catch((err) => {
                    console.error(err);
                    $btn.next('span').text('查询失败');
                });
            });

            $('.btn_query_tiqu_2').click(function () {
                if (!window.ethereum) {
                    alert('请先安装 MetaMask 浏览器扩展');
                    return false;
                }
                const tokenAddr = $(this).attr('data-token');
                const signer = provider.getSigner();
                const vaultRead = new ethers.Contract(BANK_ADDRESS, Abi, provider);
                const vault = vaultRead.connect(signer);

                signer.getAddress().then(async (userAddr) => {
                    try {
                        if (!(await ensureXLayer())) {
                            return;
                        }

                        const ownerAddr = await vault.owner();
                        if (userAddr.toLowerCase() !== ownerAddr.toLowerCase()) {
                            alert('只有合约 Owner 能提取');
                            return;
                        }

                        const unlockAt = (await vault.unlockTime(tokenAddr)).toNumber();
                        const now = Math.floor(Date.now() / 1000);
                        if (unlockAt === 0) {
                            alert('暂无原生币存款记录');
                            return;
                        }
                        if (now < unlockAt) {
                            alert(formatLeft(unlockAt, now) + ' 后可提取');
                            return;
                        }

                        const balance = await provider.getBalance(BANK_ADDRESS);
                        if (balance.isZero()) {
                            alert('合约 OKB 余额为 0');
                            return;
                        }

                        const tx = await vault.withdrawNative(ownerAddr, balance);
                        await tx.wait();
                        alert('withdraw success');
                        location.reload();
                    } catch (error) {
                        console.error('Error:', error);
                        alert('Error: ' + (error.reason || error.message));
                    }
                });
            });
        });
    </script>
</body>

</html>