# fixeddeposit

用 [Remix](https://remix.ethereum.org) + MetaMask 部署。链由钱包当前网络决定（例如 X Layer 付 OKB，Arbitrum 付 ETH，BSC 付 BNB）。

## 选文件

| 用途 | 文件 | 构造参数 |
| --- | --- | --- |
| **十周银行（主合约）** `TenWeekBankV2` | `contracts/TenWeekBankV2.sol` | 无，`owner` 即部署者 |
| 同上规则、旧链上名 `BTCBankTenWeekV2` | `contracts/tokens/BTCBankTenWeekV2.sol` | 无（新部署请用上一条） |
| 三日定存，合约名 `MainBankApp` | `contracts/MainBankApp.sol` | `initialOwner` = 你的钱包 |
| 定存免依赖，链上名 `FixedDepositVault` | `contracts/flattened/FixedDepositVault_flattened.sol` | 同上 |
| 代币「永不梭哈」 | `contracts/tokens/WWfToken.sol` | 无，2100 万铸给部署者 |

`BTCBankTenWeek.sol` 是 V1，只能提 ERC20，已过时。`WWfToken_flattened.sol` 仍是旧名称「参角吐纳」，不要用它部署。

前端：**X Layer 十周银行** 见 `web/bankv4-x.php`（对接 `TenWeekBankV2`）。更多说明见 `contracts/合约说明.txt`。

## 步骤

1. 在 Remix 新建 `.sol`，粘贴上表文件全文。
2. **十周银行**：编译器 **0.8.17** 或更高，无 OpenZeppelin 依赖，点 Compile。
3. **定存 / 代币**：编译器 **0.8.20** 或更高。`MainBankApp` 和 `WWfToken` 需要 OpenZeppelin **v5**。找不到文件时，把 import 改成 `@openzeppelin/contracts@5.0.1/...`。定存也可直接编译拍平文件。
4. Environment 选 **Injected Provider - MetaMask**，确认网络。
5. Contract 只选业务合约（如 `TenWeekBankV2`）。拍平文件里的 `Ownable`、`ERC20` 不要选。定存填写 `initialOwner`（非零地址），Value 留 **0**。
6. 点 Deploy，在钱包确认，复制合约地址。

规则要改就重新部署，再把资产转到新地址。浏览器验证时，编译器版本和 Optimization 要与 Remix 一致。

## 部署之后

- **十周银行（主）**：向合约转入原生币或 ERC20 后，**owner** 调用 `withdraw(token_)` 或 `withdrawETH()`；同一资产至少间隔 **7 天**；提取额由合约内算法决定（约为增量约 1/10，见源码）。
- **定存（附属）**：谁都能存。原生币 `depositNative()` 或直接转账；ERC20 先 `approve` 再 `depositERC20`。每次存入将该资产锁定 3 天。只有 `initialOwner` 能取。
- **代币**：部署者持有全部供应，之后按普通 ERC20 转账。