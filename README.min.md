# 部署

Remix（remix.ethereum.org）+ MetaMask。先切到目标链（X Layer 付 OKB，BSC 付 BNB，Arbitrum 付 ETH 等）。

**主合约（十周银行）** 贴 `contracts/TenWeekBankV2.sol`，链上名 `TenWeekBankV2`，无参数，owner 即部署者；编译器 0.8.17+，无依赖。X Layer 页 `web/bankv4-x.php` 对应该合约。

三日定存（附属）贴 `contracts/MainBankApp.sol`，`initialOwner` 填自己的钱包；免依赖则贴 `contracts/flattened/FixedDepositVault_flattened.sol`，链上名 `FixedDepositVault`。代币贴 `contracts/tokens/WWfToken.sol`，无参数。不要用 V1 `BTCBankTenWeek.sol`，也不要用仍叫「参角吐纳」的 `WWfToken_flattened.sol`。`tokens/BTCBankTenWeekV2.sol` 与主合约同规则、仅合约名不同，新部署请用 `TenWeekBankV2.sol`。

定存 / 代币编译 0.8.20+，`MainBankApp` 与 `WWfToken` 需 OpenZeppelin v5，import 可改为 `@openzeppelin/contracts@5.0.1/`。Environment 选 Injected Provider - MetaMask。只选业务合约下拉项，Value 留 0，Deploy 后复制地址。

改规则只能新部署再转资产。验证时编译器与 Optimization 与 Remix 一致。

十周银行：币转入合约后 owner 调 `withdraw` 或 `withdrawETH`，同一资产至少隔 7 天。定存：谁都能存，每次锁定 3 天，只有 initialOwner 能取。