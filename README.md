# fixeddeposit

用 [Remix](https://remix.ethereum.org) + MetaMask 部署。链由钱包当前网络决定：BSC 付 BNB，Arbitrum 付 ETH。

## 选文件

| 用途 | 文件 | 构造参数 |
| --- | --- | --- |
| 三日定存，合约名 `MainBankApp` | `contracts/MainBankApp.sol` | `initialOwner` = 你的钱包 |
| 同上，免依赖，链上名 `FixedDepositVault` | `contracts/flattened/FixedDepositVault_flattened.sol` | 同上 |
| 每周提取（ERC20 + 原生币） | `contracts/tokens/BTCBankTenWeekV2.sol` | 无，`owner` 即部署者 |
| 代币「永不梭哈」 | `contracts/tokens/WWfToken.sol` | 无，2100 万铸给部署者 |

`BTCBankTenWeek.sol` 是旧版，只能提 ERC20。`WWfToken_flattened.sol` 仍是旧名称「参角吐纳」，不要用它部署。

## 步骤

1. 在 Remix 新建 `.sol`，粘贴上表文件全文。
2. 编译器选 **0.8.20** 或更高，点 Compile。`MainBankApp` 和 `WWfToken` 需要 OpenZeppelin **v5**。找不到文件时，把 import 改成 `@openzeppelin/contracts@5.0.1/...`。定存也可直接编译拍平文件。
3. Environment 选 **Injected Provider - MetaMask**，确认网络。
4. Contract 只选业务合约。拍平文件里的 `Ownable`、`ERC20` 不要选。定存填写 `initialOwner`（非零地址），Value 留 **0**。
5. 点 Deploy，在钱包确认，复制合约地址。

规则要改就重新部署，再把资产转到新地址。浏览器验证时，编译器版本和 Optimization 要与 Remix 一致。BSC 用 bscscan.com，Arbitrum 用 arbiscan.io。

## 部署之后

- **定存**：谁都能存。原生币调用 `depositNative()` 或直接转账；ERC20 先 `approve`，再 `depositERC20`。每次存入将该资产锁定 3 天。只有 `initialOwner` 能取。
- **每周提取**：币转入合约后，`owner` 调用 `withdraw(token)` 或 `withdrawETH()`，同一资产至少间隔 7 天。
- **代币**：部署者持有全部供应，之后按普通 ERC20 转账。
