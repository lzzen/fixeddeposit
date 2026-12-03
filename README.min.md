# 部署

Remix（remix.ethereum.org）+ MetaMask。先切到目标链：BSC 付 BNB，Arbitrum 付 ETH。

三日定存贴 `contracts/MainBankApp.sol`，构造参数 `initialOwner` 填自己的钱包。免依赖则贴 `contracts/flattened/FixedDepositVault_flattened.sol`，链上名是 `FixedDepositVault`，规则相同。每周提取贴 `contracts/tokens/BTCBankTenWeekV2.sol`，无参数，owner 即部署者。代币贴 `contracts/tokens/WWfToken.sol`，无参数，2100 万铸给部署者。不要用旧版 `BTCBankTenWeek.sol`，也不要用仍叫「参角吐纳」的 `WWfToken_flattened.sol`。

新建 `.sol` 并粘贴全文，编译器选 0.8.20 或更高。`MainBankApp` 与 `WWfToken` 需要 OpenZeppelin v5，找不到文件就把 import 改成 `@openzeppelin/contracts@5.0.1/`。Environment 选 Injected Provider - MetaMask。下拉框只选业务合约，拍平文件里的 Ownable、ERC20 不要选。定存的 Value 留 0。点 Deploy，确认后复制地址。

改规则只能新部署再转资产。验证时编译器版本和 Optimization 要与 Remix 一致。

定存谁都能存：原生币 `depositNative` 或直接转账，ERC20 先 `approve` 再 `depositERC20`，每次锁定 3 天，只有 initialOwner 能取。每周提取把币转入后，owner 调 `withdraw` 或 `withdrawETH`，同一资产至少隔 7 天。
