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

$address = BANK_ADDRESS;
$okbBalance = get_native_balance_okb($address);
if ($okbBalance === null) {
    $okbBalance = '0';
}

function render_okb_row($balance, $bankAddress, $explorerUrl)
{
    $tkaddr = '0x0000000000000000000000000000000000000000';
    $row = [
        '合约地址' => $tkaddr,
        '币种' => 'OKB',
        '余额' => $balance,
        '市值(USD)' => '-',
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
</head>

<body>
<?php bank_render_nav(); ?>
    <h1>私人银行v1.4.0 X Layer</h1>
    <p>MainBankApp · 链 ID 196 · 原生币锁定 3 天后 owner 可提取全部 OKB。</p>

    <?php echo render_okb_row($okbBalance, $address, EXPLORER_CONTRACT); ?>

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

        $(function () {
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