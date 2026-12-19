<?php

const XLAYER_RPC = 'https://rpc.xlayer.tech';
const BANK_ADDRESS = '0x027d2c19A52957F9ed9aC0397e13b56B3FBE8F90';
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

/** @return array{price: float, source: string}|null */
function get_btc_usd_price_okx()
{
    $raw = http_get_text('https://www.okx.com/api/v5/market/ticker?instId=BTC-USDT');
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
    return ['price' => $price, 'source' => 'OKX BTC-USDT'];
}

/** @return array{price: float, source: string}|null */
function get_btc_usd_price_binance()
{
    $raw = http_get_text('https://api.binance.com/api/v3/ticker/price?symbol=BTCUSDT');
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
    return ['price' => $price, 'source' => 'Binance BTCUSDT'];
}

/** @return array{price: float, source: string}|null */
function get_btc_usd_price_coingecko()
{
    $raw = http_get_text('https://api.coingecko.com/api/v3/simple/price?ids=bitcoin&vs_currencies=usd');
    if ($raw === null) {
        return null;
    }
    $json = json_decode($raw);
    if (!$json || !isset($json->bitcoin->usd)) {
        return null;
    }
    $price = (float) $json->bitcoin->usd;
    if ($price <= 0) {
        return null;
    }
    return ['price' => $price, 'source' => 'CoinGecko BTC'];
}

/** @return array{price: float, source: string}|null */
function get_btc_usd_price()
{
    foreach ([
        'get_btc_usd_price_okx',
        'get_btc_usd_price_binance',
        'get_btc_usd_price_coingecko',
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

function http_post_json(string $url, string $body, int $timeout = 25): array
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $res === false ? '' : $res];
}

function hex_to_dec_string($hex): string
{
    $hex = strtolower((string) $hex);
    if (str_starts_with($hex, '0x')) {
        $hex = substr($hex, 2);
    }
    $hex = ltrim($hex, '0');
    if ($hex === '') {
        return '0';
    }
    $dec = '0';
    foreach (str_split($hex) as $ch) {
        $dec = bcmul($dec, '16', 0);
        $dec = bcadd($dec, (string) hexdec($ch), 0);
    }
    return $dec;
}

function format_token_amount(string $raw, int $decimals): string
{
    $places = 6;
    if ($raw === '0') {
        return '0.' . str_repeat('0', $places);
    }
    $scale = bcpow('10', (string) max($decimals, 0), 0);
    $whole = bcdiv($raw, $scale, 0);
    if ($decimals <= 0) {
        return $whole . '.' . str_repeat('0', $places);
    }
    $rem = bcmod($raw, $scale);
    $frac = str_pad($rem, $decimals, '0', STR_PAD_LEFT);
    $frac = substr($frac, 0, $places);
    return $whole . '.' . str_pad($frac, $places, '0');
}

function abi_string(?string $hex): string
{
    if (!is_string($hex) || strlen($hex) < 4) {
        return '';
    }
    $h = substr($hex, 2);
    if (strlen($h) === 64) {
        $raw = hex2bin($h);
        return $raw === false ? '' : rtrim($raw, "\x00");
    }
    if (strlen($h) < 128) {
        return '';
    }
    $len = hexdec(substr($h, 64, 64));
    if ($len <= 0 || $len > 128) {
        return '';
    }
    $raw = hex2bin(substr($h, 128, $len * 2));
    return $raw === false ? '' : $raw;
}

function xlayer_rpc_error_is_rate_limit($error): bool
{
    $msg = strtolower((string) (is_object($error) ? ($error->message ?? '') : $error));
    return str_contains($msg, 'rate') || str_contains($msg, 'too many');
}

/** @param array<int, array{0:string,1:array}> $calls */
function xlayer_rpc_batch_retry(array $calls, int $attempts = 6): ?array
{
    $payload = [];
    foreach ($calls as $i => $call) {
        $payload[] = [
            'jsonrpc' => '2.0',
            'id' => $i,
            'method' => $call[0],
            'params' => $call[1],
        ];
    }
    $body = json_encode($payload);
    for ($try = 0; $try < $attempts; $try++) {
        [$code, $raw] = http_post_json(XLAYER_RPC, $body, 30);
        $decoded = json_decode($raw);
        if ($code === 429 || (is_object($decoded) && isset($decoded->error) && xlayer_rpc_error_is_rate_limit($decoded->error))) {
            usleep(400000 * ($try + 1));
            continue;
        }
        if (is_object($decoded) && isset($decoded->error)) {
            return null;
        }
        if (!is_array($decoded)) {
            usleep(300000 * ($try + 1));
            continue;
        }
        $byId = [];
        $retry = false;
        foreach ($decoded as $item) {
            if (!is_object($item) || !isset($item->id)) {
                $retry = true;
                break;
            }
            if (isset($item->error)) {
                if (xlayer_rpc_error_is_rate_limit($item->error)) {
                    $retry = true;
                    break;
                }
                return null;
            }
            $byId[(int) $item->id] = $item;
        }
        if ($retry) {
            usleep(400000 * ($try + 1));
            continue;
        }
        $ordered = [];
        for ($i = 0; $i < count($calls); $i++) {
            if (!isset($byId[$i]->result)) {
                return null;
            }
            $ordered[] = $byId[$i];
        }
        return $ordered;
    }
    return null;
}

function xlayer_block_number(): ?int
{
    $items = xlayer_rpc_batch_retry([['eth_blockNumber', []]]);
    if ($items === null || !isset($items[0]->result)) {
        return null;
    }
    return (int) hexdec($items[0]->result);
}

function xlayer_code_at(string $address, int $block): ?string
{
    $items = xlayer_rpc_batch_retry([['eth_getCode', [$address, '0x' . dechex($block)]]]);
    if ($items === null || !isset($items[0]->result) || !is_string($items[0]->result)) {
        return null;
    }
    return $items[0]->result;
}

function xlayer_find_deploy_block(string $address, int $latest): ?int
{
    $tip = xlayer_code_at($address, $latest);
    if ($tip === null) {
        return null;
    }
    if (strlen($tip) <= 2) {
        return $latest;
    }
    $lo = 1;
    $hi = $latest;
    while ($lo < $hi) {
        $mid = intdiv($lo + $hi, 2);
        $code = xlayer_code_at($address, $mid);
        if ($code === null) {
            return null;
        }
        if (strlen($code) > 2) {
            $hi = $mid;
        } else {
            $lo = $mid + 1;
        }
    }
    return $lo;
}

function xlayer_eth_call(string $to, string $data): ?string
{
    $items = xlayer_rpc_batch_retry([['eth_call', [['to' => $to, 'data' => $data], 'latest']]]);
    if ($items === null || !isset($items[0]->result) || !is_string($items[0]->result) || $items[0]->result === '0x') {
        return null;
    }
    return $items[0]->result;
}

/** @return array{tokens: array<int, string>, lastBlock: int} */
function xlayer_scan_transfers(string $address, int $fromBlock, int $toBlock): array
{
    $topic0 = '0xddf252ad1be2c89b69c2b068fc378daa952ba7f163c4a11628f55a4df523b3ef';
    $topic2 = '0x' . str_repeat('0', 24) . substr(strtolower($address), 2);
    $found = [];
    $cursor = $fromBlock;
    while ($cursor <= $toBlock) {
        $calls = [];
        $batchStart = $cursor;
        for ($n = 0; $n < 5 && $cursor <= $toBlock; $n++) {
            $end = min($cursor + 99, $toBlock);
            $calls[] = ['eth_getLogs', [[
                'fromBlock' => '0x' . dechex($cursor),
                'toBlock' => '0x' . dechex($end),
                'topics' => [$topic0, null, $topic2],
            ]]];
            $cursor = $end + 1;
        }
        $items = xlayer_rpc_batch_retry($calls);
        if ($items === null) {
            return ['tokens' => array_keys($found), 'lastBlock' => $batchStart - 1];
        }
        foreach ($items as $item) {
            foreach ($item->result as $log) {
                $token = strtolower((string) ($log->address ?? ''));
                if (preg_match('/^0x[0-9a-f]{40}$/', $token)) {
                    $found[$token] = true;
                }
            }
        }
    }
    return ['tokens' => array_keys($found), 'lastBlock' => $toBlock];
}

function xlayer_watch_tokens(): array
{
    return [
        ['address' => '0xb6ceceab302e2e4948951ee7843fc24e92933061', 'symbol' => 'USDC', 'decimals' => 6],
        ['address' => '0x74b7f16337b8972027f6196a17a631ac6de26d22', 'symbol' => 'USDC', 'decimals' => 6],
        ['address' => '0xa8ce8aee21bc2a48a5ef670afcc9274c7bbbc035', 'symbol' => 'USDC.e', 'decimals' => 6],
        ['address' => '0x1e4a5963abfd975d8c9021ce480b42188849d41d', 'symbol' => 'USDT', 'decimals' => 6],
        ['address' => '0x779ded0c9e1022225f8e0630b35a9b54be713736', 'symbol' => 'USDT0', 'decimals' => 6],
        ['address' => '0x4ae46a509f6b1d9056937ba4500cb143933d2dc8', 'symbol' => 'USDG', 'decimals' => 6],
        ['address' => '0xc5015b9d9161dca7e18e32f6f25c4ad850731fd4', 'symbol' => 'DAI', 'decimals' => 18],
        ['address' => '0xe538905cf8410324e03a5a23c1c177a474d59b2b', 'symbol' => 'WOKB', 'decimals' => 18],
        ['address' => '0xe7b000003a45145decf8a28fc755ad5ec5ea025a', 'symbol' => 'xETH', 'decimals' => 18],
        ['address' => '0xb7c00000bcdeef966b20b3d884b98e64d2b06b4f', 'symbol' => 'xBTC', 'decimals' => 8],
        ['address' => '0x505000008de8748dbd4422ff4687a4fc9beba15b', 'symbol' => 'xSOL', 'decimals' => 9],
        ['address' => '0xafeab3b85b6a56cf5f02317f0f7a23340eb983d7', 'symbol' => 'xBETH', 'decimals' => 18],
        ['address' => '0x14a686103854dab7b8801e31979caa595835b25d', 'symbol' => 'xOKSOL', 'decimals' => 9],
    ];
}

function xlayer_batch_token_raw_balances(string $holder, array $tokenAddresses): array
{
    $pad = str_repeat('0', 24) . substr(strtolower($holder), 2);
    $out = [];
    foreach (array_chunk(array_values($tokenAddresses), 8) as $chunk) {
        $calls = [];
        foreach ($chunk as $token) {
            $calls[] = ['eth_call', [['to' => $token, 'data' => '0x70a08231' . $pad], 'latest']];
        }
        $items = xlayer_rpc_batch_retry($calls);
        if ($items === null) {
            foreach ($chunk as $token) {
                $rawHex = xlayer_eth_call($token, '0x70a08231' . $pad);
                $out[$token] = ($rawHex === null || strlen($rawHex) < 3) ? null : hex_to_dec_string($rawHex);
            }
            continue;
        }
        foreach ($chunk as $i => $token) {
            $rawHex = $items[$i]->result ?? null;
            $out[$token] = (!is_string($rawHex) || $rawHex === '0x') ? null : hex_to_dec_string($rawHex);
        }
    }
    return $out;
}

function xlayer_cached_tokens(string $address): array
{
    $path = sys_get_temp_dir() . '/fixeddeposit-xlayer-scan.json';
    if (!is_file($path)) {
        return [];
    }
    $cache = json_decode((string) file_get_contents($path), true);
    if (!is_array($cache) || strtolower((string) ($cache['address'] ?? '')) !== strtolower($address)) {
        return [];
    }
    $tokens = [];
    foreach ($cache['tokens'] ?? [] as $token) {
        $token = strtolower((string) $token);
        if (preg_match('/^0x[0-9a-f]{40}$/', $token)) {
            $tokens[] = $token;
        }
    }
    return $tokens;
}

function xlayer_recent_transfer_tokens(string $address, int $lookback = 1000): array
{
    $latest = xlayer_block_number();
    if ($latest === null) {
        return [];
    }
    $from = max(1, $latest - $lookback + 1);
    $scan = xlayer_scan_transfers($address, $from, $latest);
    return $scan['tokens'];
}

function xlayer_known_tokens(string $address): array
{
    @set_time_limit(0);
    $path = sys_get_temp_dir() . '/fixeddeposit-xlayer-scan.json';
    $fh = fopen($path, 'c+');
    if ($fh === false) {
        return [];
    }
    flock($fh, LOCK_EX);
    $cache = json_decode((string) stream_get_contents($fh), true);
    if (!is_array($cache) || strtolower((string) ($cache['address'] ?? '')) !== strtolower($address)) {
        $cache = ['address' => strtolower($address), 'deployBlock' => null, 'lastBlock' => null, 'tokens' => []];
    }
    $latest = xlayer_block_number();
    $tokens = [];
    foreach ($cache['tokens'] as $token) {
        $token = strtolower((string) $token);
        if (preg_match('/^0x[0-9a-f]{40}$/', $token)) {
            $tokens[$token] = true;
        }
    }
    if ($latest !== null) {
        if (empty($cache['deployBlock'])) {
            $deployBlock = xlayer_find_deploy_block($address, $latest);
            if ($deployBlock !== null) {
                $cache['deployBlock'] = $deployBlock;
            }
        }
        $from = null;
        if (!empty($cache['deployBlock'])) {
            $from = $cache['lastBlock'] === null ? (int) $cache['deployBlock'] : ((int) $cache['lastBlock'] + 1);
        }
        if ($from !== null && $from <= $latest) {
            $scanTo = min($latest, $from + 4999);
            $scan = xlayer_scan_transfers($address, $from, $scanTo);
            foreach ($scan['tokens'] as $token) {
                $tokens[$token] = true;
            }
            $cache['lastBlock'] = $scan['lastBlock'];
        }
    }
    $cache['address'] = strtolower($address);
    $cache['tokens'] = array_keys($tokens);
    rewind($fh);
    ftruncate($fh, 0);
    fwrite($fh, json_encode($cache));
    fflush($fh);
    flock($fh, LOCK_UN);
    fclose($fh);
    return $cache['tokens'];
}

function xlayer_native_raw(string $address): ?string
{
    $items = xlayer_rpc_batch_retry([['eth_getBalance', [$address, 'latest']]]);
    if ($items === null || !isset($items[0]->result)) {
        return null;
    }
    return hex_to_dec_string($items[0]->result);
}

function token_price_fallback(string $address, string $symbol): ?array
{
    $stable = ['USDT', 'USDC', 'DAI', 'USDG'];
    if (in_array(strtoupper($symbol), $stable, true)) {
        return ['price' => 1.0, 'source' => '稳定币面值'];
    }
    $raw = http_get_text('https://api.dexscreener.com/latest/dex/tokens/' . $address, 8);
    $json = $raw ? json_decode($raw) : null;
    if ($json && !empty($json->pairs) && is_array($json->pairs)) {
        foreach ($json->pairs as $pair) {
            $price = (float) ($pair->priceUsd ?? 0);
            if ($price > 0) {
                return ['price' => $price, 'source' => 'Dexscreener'];
            }
        }
    }
    if (preg_match('/^[A-Za-z0-9]{2,12}$/', $symbol)) {
        $inst = strtoupper($symbol) . '-USDT';
        $ticker = http_get_text('https://www.okx.com/api/v5/market/ticker?instId=' . rawurlencode($inst), 8);
        $okx = $ticker ? json_decode($ticker) : null;
        if ($okx && ($okx->code ?? '') === '0' && !empty($okx->data[0]->last)) {
            $price = (float) $okx->data[0]->last;
            if ($price > 0) {
                return ['price' => $price, 'source' => 'OKX ' . $inst];
            }
        }
    }
    if (strtoupper($symbol) === 'XBTC') {
        $btc = get_btc_usd_price();
        if ($btc !== null) {
            return ['price' => $btc['price'], 'source' => $btc['source'] . '（xBTC 按 BTC）'];
        }
    }
    return null;
}

function get_xlayer_token_usd_prices(array $held): array
{
    $map = [];
    if (!$held) {
        return $map;
    }
    $addrs = [];
    foreach ($held as $asset) {
        $addrs[] = $asset['address'];
    }
    $url = 'https://api.coingecko.com/api/v3/simple/token_price/x-layer?contract_addresses='
        . implode(',', $addrs) . '&vs_currencies=usd';
    $raw = http_get_text($url, 8);
    $json = $raw ? json_decode($raw) : null;
    if (is_object($json)) {
        foreach ($json as $addr => $info) {
            $price = (float) ($info->usd ?? 0);
            if ($price > 0) {
                $map[strtolower((string) $addr)] = ['price' => $price, 'source' => 'CoinGecko'];
            }
        }
    }
    foreach ($held as $asset) {
        $key = strtolower($asset['address']);
        if (isset($map[$key])) {
            continue;
        }
        $fallback = token_price_fallback($asset['address'], $asset['symbol']);
        if ($fallback !== null) {
            $map[$key] = $fallback;
        }
    }
    return $map;
}

function asset_usd_cell(string $value, string $symbol, ?array $priceInfo, bool $native): string
{
    $title = '';
    if ($priceInfo !== null) {
        $title = sprintf('%s≈$%s（%s）', $symbol, number_format($priceInfo['price'], 4, '.', ''), $priceInfo['source']);
    }
    $class = $native ? ' class="okb-usd-cell"' : '';
    return '<span' . $class . ' title="' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '">'
        . htmlspecialchars($value, ENT_QUOTES, 'UTF-8') . '</span>';
}

function asset_table_row(string $token, string $symbol, string $amount, string $rawAmount, bool $native, ?array $priceInfo, string $explorerUrl): array
{
    $tokenEsc = htmlspecialchars($token, ENT_QUOTES, 'UTF-8');
    $rawEsc = htmlspecialchars($rawAmount, ENT_QUOTES, 'UTF-8');
    $usd = format_balance_usd($amount, $priceInfo);
    return [
        '合约地址' => $tokenEsc,
        '币种' => htmlspecialchars($symbol, ENT_QUOTES, 'UTF-8'),
        '余额' => htmlspecialchars($amount, ENT_QUOTES, 'UTF-8'),
        '市值(USD)' => asset_usd_cell($usd, $symbol, $priceInfo, $native),
        '提取时间' => '<button data-token="' . $tokenEsc . '" class="btn_query_tiqu">QUERY</button> <span></span>',
        '本站提取' => '<button data-iseth="' . ($native ? '1' : '0') . '" data-token="' . $tokenEsc . '" data-amount="' . $rawEsc . '" class="btn_query_tiqu_2">提现</button> <span></span>',
        '操作' => '<a href="' . htmlspecialchars($explorerUrl, ENT_QUOTES, 'UTF-8') . '#readContract" target="btcbank" rel="noopener">查看合约</a>',
    ];
}

function render_asset_table(array $rows): string
{
    if (!$rows) {
        return '<p>未扫描到资产。</p>';
    }
    $html = '<table>';
    $html .= '<tr><th>' . implode('</th><th>', array_keys($rows[0])) . '</th></tr>';
    foreach ($rows as $row) {
        $html .= '<tr><td>' . implode('</td><td>', $row) . '</td></tr>';
    }
    $html .= '</table>';
    return $html;
}

function local_config(): array
{
    static $loaded = false;
    static $config = [];
    if ($loaded) {
        return $config;
    }
    $loaded = true;
    $path = dirname(__DIR__) . '/config.local.php';
    if (!is_file($path)) {
        return $config;
    }
    $data = include $path;
    if (is_array($data)) {
        $config = $data;
    }
    return $config;
}

function zerion_api_key(): string
{
    return trim((string) (local_config()['zerion_api_key'] ?? ''));
}

function http_get_status(string $url, array $headers, int $timeout = 15): array
{
    $ch = curl_init();
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_SSL_VERIFYPEER => true,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return [$code, $res === false ? '' : $res];
}

/** @return array{okbBalance:string,okbPrice:?array,html:string}|null */
function zerion_portfolio(string $address, string $explorerUrl): ?array
{
    $key = zerion_api_key();
    if ($key === '') {
        return null;
    }
    $query = http_build_query([
        'filter[chain_ids]' => 'okbchain',
        'filter[position_types]' => 'wallet',
        'filter[trash]' => 'only_non_trash',
        'currency' => 'usd',
        'sort' => 'value',
    ]);
    $url = 'https://api.zerion.io/v1/wallets/' . rawurlencode($address) . '/positions/?' . $query;
    [$code, $raw] = http_get_status($url, [
        'Accept: application/json',
        'Authorization: Basic ' . base64_encode($key . ':'),
    ], 15);
    $json = json_decode($raw);
    if ($code !== 200 || !is_object($json) || !is_array($json->data ?? null)) {
        return null;
    }

    $native = '0x0000000000000000000000000000000000000000';
    $nativeRow = null;
    $held = [];
    foreach ($json->data as $item) {
        $attr = $item->attributes ?? null;
        $info = $attr->fungible_info ?? null;
        $qty = $attr->quantity ?? null;
        if (!is_object($attr) || !is_object($qty)) {
            continue;
        }
        $rawAmount = (string) ($qty->int ?? '');
        if ($rawAmount === '' || !preg_match('/^\d+$/', $rawAmount) || bccomp($rawAmount, '0') !== 1) {
            continue;
        }
        $decimals = (int) ($qty->decimals ?? 18);
        if ($decimals < 0 || $decimals > 36) {
            $decimals = 18;
        }
        $token = $native;
        foreach ($info->implementations ?? [] as $impl) {
            if (($impl->chain_id ?? '') !== 'okbchain') {
                continue;
            }
            $implAddress = strtolower((string) ($impl->address ?? ''));
            if (preg_match('/^0x[0-9a-f]{40}$/', $implAddress)) {
                $token = $implAddress;
            }
            break;
        }
        $symbol = trim((string) ($info->symbol ?? ''));
        if ($symbol === '') {
            $symbol = $token === $native ? 'OKB' : (substr($token, 0, 6) . '…' . substr($token, -4));
        }
        $price = is_numeric($attr->price ?? null) ? (float) $attr->price : 0.0;
        $priceInfo = $price > 0 ? ['price' => $price, 'source' => 'Zerion'] : null;
        $amount = format_token_amount($rawAmount, $decimals);
        $row = [
            'token' => $token,
            'symbol' => $symbol,
            'amount' => $amount,
            'raw' => $rawAmount,
            'native' => $token === $native,
            'price' => $priceInfo,
            'usd' => is_numeric($attr->value ?? null) ? (float) $attr->value : 0.0,
        ];
        if ($row['native'] && $nativeRow === null) {
            $nativeRow = $row;
        } else {
            $held[] = $row;
        }
    }
    usort($held, function ($a, $b) {
        return $b['usd'] <=> $a['usd'];
    });

    $okbPrice = $nativeRow['price'] ?? get_okb_usd_price();
    $okbBalance = $nativeRow['amount'] ?? '0.000000';
    $okbRaw = $nativeRow['raw'] ?? '0';
    if ($nativeRow === null) {
        $rpcRaw = xlayer_native_raw($address);
        if ($rpcRaw !== null) {
            $okbRaw = $rpcRaw;
            $okbBalance = format_token_amount($rpcRaw, 18);
        }
    }
    $rows = [asset_table_row($native, 'OKB', $okbBalance, $okbRaw, true, $okbPrice, $explorerUrl)];
    foreach ($held as $asset) {
        $rows[] = asset_table_row(
            $asset['token'],
            $asset['symbol'],
            $asset['amount'],
            $asset['raw'],
            false,
            $asset['price'],
            $explorerUrl
        );
    }
    return [
        'okbBalance' => $okbBalance,
        'okbPrice' => $okbPrice,
        'html' => render_asset_table($rows),
    ];
}

function xlayerscan_down_path(): string
{
    return sys_get_temp_dir() . '/fixeddeposit-xlayerscan-down';
}

/** @return array<int, array{address:string,symbol:string,decimals:int}>|null null when the explorer is unreachable */
function xlayerscan_tokens(string $address): ?array
{
    $down = xlayerscan_down_path();
    if (is_file($down) && (time() - filemtime($down)) < 600) {
        return null;
    }
    $url = 'https://api.xlayerscan.com/api?' . http_build_query([
        'module' => 'account',
        'action' => 'tokentx',
        'address' => $address,
        'page' => '1',
        'offset' => '100',
        'sort' => 'desc',
    ]);
    $raw = http_get_text($url, 4);
    $json = $raw ? json_decode($raw) : null;
    if (!is_object($json) || !isset($json->status)) {
        @touch($down);
        return null;
    }
    @unlink($down);
    if ((string) $json->status !== '1') {
        $message = (string) ($json->message ?? '');
        if (stripos($message, 'No token transfers') !== false) {
            return [];
        }
        @touch($down);
        return null;
    }
    if (!is_array($json->result)) {
        return [];
    }
    $byAddr = [];
    foreach ($json->result as $tx) {
        $token = strtolower((string) ($tx->contractAddress ?? ''));
        if (!preg_match('/^0x[0-9a-f]{40}$/', $token)) {
            continue;
        }
        $decimals = (int) ($tx->tokenDecimal ?? 18);
        if ($decimals < 0 || $decimals > 36) {
            $decimals = 18;
        }
        $byAddr[$token] = [
            'address' => $token,
            'symbol' => trim((string) ($tx->tokenSymbol ?? '')),
            'decimals' => $decimals,
        ];
    }
    return array_values($byAddr);
}

function portfolio_held_tokens(string $address): array
{
    $metaByAddr = [];
    foreach (xlayer_watch_tokens() as $item) {
        $token = strtolower($item['address']);
        $metaByAddr[$token] = [
            'address' => $token,
            'symbol' => $item['symbol'],
            'decimals' => $item['decimals'],
        ];
    }
    $watchBalances = xlayer_batch_token_raw_balances($address, array_keys($metaByAddr));

    $listed = xlayerscan_tokens($address);
    if (is_array($listed)) {
        foreach ($listed as $item) {
            $token = strtolower((string) ($item['address'] ?? ''));
            if (!preg_match('/^0x[0-9a-f]{40}$/', $token)) {
                continue;
            }
            $prev = $metaByAddr[$token] ?? ['address' => $token, 'symbol' => '', 'decimals' => null];
            if (trim((string) ($item['symbol'] ?? '')) !== '') {
                $prev['symbol'] = trim((string) $item['symbol']);
            }
            if (isset($item['decimals']) && $item['decimals'] !== null) {
                $prev['decimals'] = $item['decimals'];
            }
            $metaByAddr[$token] = $prev;
        }
    }
    foreach (array_merge(xlayer_cached_tokens($address), xlayer_recent_transfer_tokens($address)) as $token) {
        $token = strtolower((string) $token);
        if (!isset($metaByAddr[$token]) && preg_match('/^0x[0-9a-f]{40}$/', $token)) {
            $metaByAddr[$token] = ['address' => $token, 'symbol' => '', 'decimals' => null];
        }
    }

    $extra = [];
    foreach (array_keys($metaByAddr) as $token) {
        if (!array_key_exists($token, $watchBalances)) {
            $extra[] = $token;
        }
    }
    $balances = $watchBalances + ($extra ? xlayer_batch_token_raw_balances($address, $extra) : []);
    $held = [];
    foreach ($metaByAddr as $token => $item) {
        $rawDec = $balances[$token] ?? null;
        if ($rawDec === null || bccomp($rawDec, '0') !== 1) {
            continue;
        }
        $symbol = trim((string) $item['symbol']);
        $decimals = $item['decimals'];
        if ($symbol === '') {
            $symbol = trim(abi_string(xlayer_eth_call($token, '0x95d89b41')));
        }
        if ($symbol === '') {
            $symbol = substr($token, 0, 6) . '…' . substr($token, -4);
        }
        if ($decimals === null) {
            $decimalsHex = xlayer_eth_call($token, '0x313ce567');
            $decimals = is_string($decimalsHex) ? (int) hexdec($decimalsHex) : 18;
            if ($decimals < 0 || $decimals > 36) {
                $decimals = 18;
            }
        }
        $held[] = [
            'address' => $token,
            'symbol' => $symbol,
            'raw' => $rawDec,
            'amount' => format_token_amount($rawDec, (int) $decimals),
        ];
    }
    return $held;
}

function build_xlayer_portfolio(string $address, string $explorerUrl): array
{
    $nativeRaw = xlayer_native_raw($address);
    if ($nativeRaw === null) {
        $nativeRaw = '0';
    }
    $nativeAmount = format_token_amount($nativeRaw, 18);
    $okbPrice = get_okb_usd_price();
    $native = '0x0000000000000000000000000000000000000000';

    $held = portfolio_held_tokens($address);
    $prices = get_xlayer_token_usd_prices($held);
    usort($held, function ($a, $b) use ($prices) {
        $pa = $prices[strtolower($a['address'])]['price'] ?? 0;
        $pb = $prices[strtolower($b['address'])]['price'] ?? 0;
        return ((float) $b['amount'] * $pb) <=> ((float) $a['amount'] * $pa);
    });

    $rows = [asset_table_row($native, 'OKB', $nativeAmount, $nativeRaw, true, $okbPrice, $explorerUrl)];
    foreach ($held as $asset) {
        $key = strtolower($asset['address']);
        $rows[] = asset_table_row(
            $asset['address'],
            $asset['symbol'],
            $asset['amount'],
            $asset['raw'],
            false,
            $prices[$key] ?? null,
            $explorerUrl
        );
    }
    return [
        'okbBalance' => $nativeAmount,
        'okbPrice' => $okbPrice,
        'html' => render_asset_table($rows),
    ];
}

function format_chain_left(int $unlockAt, int $chainNow): string
{
    if ($chainNow >= $unlockAt) {
        return '能';
    }
    $left = $unlockAt - $chainNow;
    return intdiv($left, 86400) . '天'
        . intdiv($left % 86400, 3600) . '小时'
        . intdiv($left % 3600, 60) . '分钟';
}

function xlayer_chain_now(): ?int
{
    $items = xlayer_rpc_batch_retry([['eth_getBlockByNumber', ['latest', false]]]);
    if ($items === null || !isset($items[0]->result->timestamp)) {
        return null;
    }
    return (int) hexdec($items[0]->result->timestamp);
}

function xlayer_contract_asset_balance_raw(string $asset): ?string
{
    $asset = strtolower(trim($asset));
    $native = '0x0000000000000000000000000000000000000000';
    if ($asset === $native) {
        return xlayer_native_raw(BANK_ADDRESS);
    }
    $holder = str_pad(substr(BANK_ADDRESS, 2), 64, '0', STR_PAD_LEFT);
    $rawHex = xlayer_eth_call($asset, '0x70a08231' . $holder);
    if ($rawHex === null || strlen($rawHex) < 66) {
        return null;
    }
    return hex_to_dec_string($rawHex);
}

function xlayer_raw_amount_is_zero(?string $dec): bool
{
    if ($dec === null) {
        return false;
    }
    $trimmed = ltrim($dec, '0');
    return $trimmed === '';
}

function xlayer_ten_week_status(string $asset, int $chainNow): ?array
{
    $data = '0x5719c063' . str_pad(substr($asset, 2), 64, '0', STR_PAD_LEFT);
    $raw = xlayer_eth_call(BANK_ADDRESS, $data);
    if ($raw === null || strlen($raw) < 66) {
        return null;
    }
    $lastWithdraw = (int) hexdec(substr($raw, 2, 64));
    $unlockAt = $lastWithdraw + 86400 * 7;
    return [
        'ok' => true,
        'mode' => 'ten_week',
        'lastWithdrawTime' => $lastWithdraw,
        'unlockAt' => $unlockAt,
        'chainNow' => $chainNow,
        'text' => format_chain_left($unlockAt, $chainNow),
    ];
}

function xlayer_fixed_deposit_unlock_status(string $asset, int $chainNow): ?array
{
    $data = '0x76b467b7' . str_repeat('0', 24) . substr($asset, 2);
    $raw = xlayer_eth_call(BANK_ADDRESS, $data);
    if ($raw === null) {
        return null;
    }
    $unlockAt = (int) hexdec($raw);
    return [
        'ok' => true,
        'mode' => 'fixed_deposit',
        'unlockAt' => $unlockAt,
        'chainNow' => $chainNow,
        'text' => format_chain_left($unlockAt, $chainNow),
    ];
}

function xlayer_unlock_status(string $asset): array
{
    $asset = strtolower(trim($asset));
    if (!preg_match('/^0x[0-9a-f]{40}$/', $asset)) {
        return ['ok' => false, 'text' => '代币地址无效'];
    }
    $chainNow = xlayer_chain_now();
    if ($chainNow === null) {
        return ['ok' => false, 'text' => '链上时间查询失败，请稍后重试'];
    }

    $balanceRaw = xlayer_contract_asset_balance_raw($asset);
    if ($balanceRaw === null) {
        return ['ok' => false, 'text' => '余额查询失败，请稍后重试'];
    }
    if (xlayer_raw_amount_is_zero($balanceRaw)) {
        return [
            'ok' => true,
            'text' => '合约内该资产余额为 0',
            'chainNow' => $chainNow,
            'balance' => '0',
        ];
    }

    $status = xlayer_ten_week_status($asset, $chainNow);
    if ($status === null) {
        $status = xlayer_fixed_deposit_unlock_status($asset, $chainNow);
    }
    if ($status === null) {
        return ['ok' => false, 'text' => '查询失败（请确认合约地址与 TenWeekBankV2 / 定存金库类型一致）'];
    }
    return $status;
}

if (isset($_GET['unlock'])) {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(xlayer_unlock_status((string) $_GET['unlock']), JSON_UNESCAPED_UNICODE);
    exit;
}

$built = build_xlayer_portfolio(BANK_ADDRESS, EXPLORER_CONTRACT);
$address = BANK_ADDRESS;
$okbBalance = $built['okbBalance'];
$okbPriceInfo = $built['okbPrice'];
$portfolioHtml = $built['html'];

require_once __DIR__ . '/includes/bank_common.php';
$bank_page_id = 'bankv4-x';

?>
<html>

<head>
    <script src="jquery.min.js"></script>
    <script src="ethers.umd.min.js" type="application/javascript"></script>
    <title>十周银行v1.4.0 X Layer</title>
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
        十周银行v1.4.0 X Layer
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
    <p>TenWeekBankV2 · 链 ID 196 · owner 每周可对该资产提取一次（约为上次存入后存量的 1/10）。</p>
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

    <?php echo $portfolioHtml; ?>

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

        var Abi = [{"inputs":[],"stateMutability":"payable","type":"constructor"},{"inputs":[],"name":"owner","outputs":[{"internalType":"address payable","name":"","type":"address"}],"stateMutability":"view","type":"function"},{"inputs":[{"internalType":"contract IERC20","name":"","type":"address"}],"name":"tokenCubes","outputs":[{"internalType":"uint32","name":"lastWithdrawTime","type":"uint32"},{"internalType":"uint256","name":"withdrawAmount","type":"uint256"},{"internalType":"uint256","name":"newIncomeAmount","type":"uint256"},{"internalType":"uint256","name":"leftAmount","type":"uint256"}],"stateMutability":"view","type":"function"},{"inputs":[{"internalType":"address","name":"token_","type":"address"}],"name":"withdraw","outputs":[{"internalType":"bool","name":"","type":"bool"}],"stateMutability":"nonpayable","type":"function"},{"inputs":[],"name":"withdrawETH","outputs":[{"internalType":"bool","name":"","type":"bool"}],"stateMutability":"nonpayable","type":"function"},{"stateMutability":"payable","type":"receive"}];

        const WITHDRAW_PERIOD_SEC = 86400 * 7;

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
                const $out = $btn.next('span');
                const tokenAddr = $btn.attr('data-token');
                $out.text('…');
                fetch('bankv4-x.php?unlock=' + encodeURIComponent(tokenAddr), { cache: 'no-store' })
                    .then(function (res) { return res.json(); })
                    .then(function (data) {
                        $out.text((data && data.text) ? data.text : '查询失败');
                    })
                    .catch(function () { $out.text('网络或服务器异常，请重试'); });
            });

            $('.btn_query_tiqu_2').click(function () {
                if (!window.ethereum) {
                    alert('请先安装 MetaMask 浏览器扩展');
                    return false;
                }
                const $btn = $(this);
                const tokenAddr = $btn.attr('data-token');
                const isETH = $btn.attr('data-iseth');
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

                        const amount = ethers.BigNumber.from($btn.attr('data-amount') || '0');
                        if (amount.isZero()) {
                            alert('合约内该资产余额为 0，无法提取');
                            return;
                        }

                        vault.tokenCubes(tokenAddr).then(async (res) => {
                            const lastWithdrawTime = ethers.BigNumber.from(res[0]).toNumber();
                            const timestamp = Math.floor(Date.now() / 1000);
                            if (lastWithdrawTime + WITHDRAW_PERIOD_SEC < timestamp) {
                                try {
                                    const tx = isETH == 1
                                        ? await vault.withdrawETH()
                                        : await vault.withdraw(tokenAddr);
                                    await tx.wait();
                                    alert('withdraw success');
                                    location.reload();
                                } catch (error) {
                                    console.error('Error:', error);
                                    alert('Error: ' + (error.reason || error.message));
                                }
                            } else {
                                const lefttime = lastWithdrawTime + WITHDRAW_PERIOD_SEC - timestamp;
                                alert(
                                    Math.floor(lefttime / 86400) + '天' +
                                    Math.floor(lefttime % 86400 / 3600) + '小时' +
                                    Math.floor(lefttime % 86400 % 3600 / 60) + '分钟' +
                                    ' 后可提取'
                                );
                            }
                        });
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