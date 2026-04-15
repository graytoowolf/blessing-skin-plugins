# Yggdrasil Standalone for Blessing Skin

**独立版 Yggdrasil Connect 插件 —— 内嵌 OIDC Provider，无需部署外部 Janus 服务。**

本插件实现了 [Yggdrasil 服务端技术规范](https://github.com/yushijinhun/authlib-injector/wiki/Yggdrasil%20%E6%9C%8D%E5%8A%A1%E7%AB%AF%E6%8A%80%E6%9C%83%E8%A7%84%E8%8C%)，可与 [authlib-injector](https://github.com/yushijinhun/authlib-injector) 及支持的启动器配合实现 Minecraft 外置登录身份验证。

同时，本插件**内嵌了完整的 OpenID Connect Provider 实现**，支持基于 OAuth 2.0 / OpenID Connect 协议的 Yggdrasil Connect 登录方式，**无需额外部署任何外部服务（如 Janus）**。

***

## ✨ 特性

- **完整 Yggdrasil API 支持**：AuthServer、SessionServer、Profile API、材质上传/重置
- **内嵌 OIDC Provider**：自动提供 OpenID Connect Discovery、JWKS、Userinfo 等端点
- **零外部依赖**：不需要部署 Node.js (Janus) 服务，仅依赖 Blessing Skin Server
- **ID Token 签发**：使用 RS256 算法签发符合 OIDC 规范的 ID Token
- **角色选择授权流**：支持 `Yggdrasil.PlayerProfiles.Select` scope 的角色选择页面
- **JWT 访问令牌**：基于 Laravel Passport Personal Access Token，支持自定义声明绑定角色 UUID
- **RSA-4096 材质签名**：Profile 属性完全兼容 Mojang 签名格式
- **双 UUID 算法**：支持 Version 3（离线兼容）和 Version 4（随机）两种算法
- **详细访问日志**：可选的请求级日志记录，便于排查问题

## 🆚 与原版插件对比

| 特性                                     | yggdrasil-api |  yggdrasil-connect  |     **yggdrasil-standalone (本插件)**    |
| -------------------------------------- | :-----------: | :-----------------: | :-----------------------------------: |
| Yggdrasil AuthServer                   |       ✅       |          ✅          |                   ✅                   |
| Yggdrasil SessionServer                |       ✅       |          ✅          |                   ✅                   |
| 材质上传/重置 API                            |       ✅       |          ✅          |                   ✅                   |
| **OpenID Connect / Yggdrasil Connect** |       ❌       |    ✅ (需部署 Janus)    |          ✅ (**内嵌，无需 Janus**)          |
| Discovery Document                     |       ❌       |      由 Janus 提供     | ✅ `/.well-known/openid-configuration` |
| JWKS 端点                                |       ❌       |      由 Janus 提供     |       ✅ `/.well-known/jwks.json`      |
| ID Token 签发                            |       ❌       |      由 Janus 签发     |             ✅ 内嵌 RS256 签发             |
| **外部服务依赖**                             |       无       | **Janus (Node.js)** |                 **无**                 |
| 部署复杂度                                  |       低       |          高          |                 **低**                 |

## 📋 环境要求

- **Blessing Skin Server >= 6**
- **PHP >= 8.1**
- **Laravel Passport**（Blessing Skin 内置）
- **OpenSSL**（用于 RSA 密钥对生成和 JWT 签名）
- 以下 PHP 扩展：`openssl`, `json`, `mbstring`

> ⚠️ **不能与** **`yggdrasil-connect`** **或** **`yggdrasil-api`** **插件同时启用！**

## 🚀 安装与配置

### 第一步：安装并启用插件

1. 将 `yggdrasil-standalone` 目录放入 Blessing Skin 的 `plugins/` 目录下
2. 在 Blessing Skin 后台 → 插件管理中启用 **Yggdrasil Standalone**

### 第二步：创建个人访问客户端

在终端中进入 Blessing Skin 根目录，执行：

```bash
php artisan yggc:create-personal-access-client
```

命令会返回一个 Client ID，将其添加到 `.env` 文件中：

```env
PASSPORT_PERSONAL_ACCESS_CLIENT_ID=<返回的Client ID>
```

> 此步骤用于启用传统的用户名/密码登录方式（AuthServer）。如果只使用 Yggdrasil Connect 登录，可在插件配置中禁用 Auth Server。

### 第三步：（可选）修复 UUID 表

如果你之前安装过原版 `yggdrasil-api` 插件，需要执行：

```bash
php artisan yggc:fix-uuid-table
```

> ⚠️ 该命令会删除 `uuid` 表中的异常数据。首次安装或从 `yggdrasil-connect` 迁移则无需执行。

### 第四步：配置插件参数

进入后台 → 插件管理 → **Yggdrasil Standalone 配置**，根据需要调整以下参数：

#### 常规配置

| 参数             | 默认值         | 说明                         |
| -------------- | ----------- | -------------------------- |
| UUID 生成算法      | v3          | `v3` 与离线 UUID 一致；`v4` 随机生成 |
| 令牌暂时失效时间       | 259200 (3天) | 令牌在此时间后暂时失效（可刷新）           |
| 令牌完全失效时间       | 604800 (7天) | 令牌在此时间后永久失效                |
| 令牌数量限制         | 10          | 每个用户最大令牌持有数                |
| 登录频率限制         | 1000 (ms)   | 两次登录之间的最小间隔                |
| 额外皮肤白名单域名      | 空           | 允许加载皮肤的其他域名                |
| 批量查询角色数上限      | 5           | 单次请求最多查询的角色数               |
| 显示快速配置板块       | 开启          | 用户中心首页显示拖拽配置组件             |
| API 地址指示 (ALI) | 开启          | 在响应头中注入 API 地址             |

#### 密钥对配置

| 参数         | 说明                           |
| ---------- | ---------------------------- |
| OpenSSL 私钥 | PEM 格式的 RSA-4096 私钥，用于材质属性签名 |

> 首次启用时插件会自动生成密钥对，也可手动点击「生成私钥」按钮创建新的。

#### OpenID Connect 配置

| 参数             | 默认值 | 说明                           |
| -------------- | --- | ---------------------------- |
| 禁用 Auth Server | 关闭  | 关闭后只能通过 Yggdrasil Connect 登录 |

### 第五步：配置启动器

在你的 Minecraft 启动器（HMCL、PCL2 等）中使用 authlib-injector，将 API 根地址设置为：

```
https://你的站点域名/api/yggdrasil
```

启动器会自动发现 OpenID Connect 配置（通过 Hello 端点返回的 `feature.openid_configuration_url` 字段）。

***

## 🔧 API 端点一览

### Yggdrasil API

| 方法       | 路径                                                              | 说明                               |
| -------- | --------------------------------------------------------------- | -------------------------------- |
| `GET`    | `/api/yggdrasil`                                                | Hello 端点（服务器元信息 + Discovery URL） |
| `POST`   | `/api/yggdrasil/authserver/authenticate`                        | 用户认证                             |
| `POST`   | `/api/yggdrasil/authserver/signout`                             | 用户登出                             |
| `POST`   | `/api/yggdrasil/authserver/refresh`                             | 刷新令牌                             |
| `POST`   | `/api/yggdrasil/authserver/validate`                            | 验证令牌                             |
| `POST`   | `/api/yggdrasil/authserver/invalidate`                          | 吊销令牌                             |
| `POST`   | `/api/yggdrasil/sessionserver/session/minecraft/join`           | 加入服务器                            |
| `GET`    | `/api/yggdrasil/sessionserver/session/minecraft/hasJoined`      | 检查是否已加入                          |
| `GET`    | `/api/yggdrasil/sessionserver/session/minecraft/profile/{uuid}` | 获取角色档案                           |
| `POST`   | `/api/yggdrasil/api/profiles/minecraft`                         | 批量查询角色                           |
| `GET`    | `/api/yggdrasil/api/users/profiles/minecraft/{name}`            | 单个角色查询                           |
| `PUT`    | `/api/yggdrasil/api/user/profile/{uuid}/{type}`                 | 上传材质                             |
| `DELETE` | `/api/yggdrasil/api/user/profile/{uuid}/{type}`                 | 重置材质                             |
| `GET`    | `/api/yggdrasil/minecraftservices/publickeys`                   | 获取公钥集                            |

### OpenID Connect 端点（内嵌）

| 方法         | 路径                                  | 说明                          |
| ---------- | ----------------------------------- | --------------------------- |
| `GET`      | `/.well-known/openid-configuration` | OIDC Discovery 文档           |
| `GET`      | `/.well-known/jwks.json`            | JSON Web Key Set            |
| `GET`      | `/yggc/userinfo`                    | UserInfo 端点（需 Bearer Token） |
| `GET/POST` | `/yggc/callback`                    | 授权回调 & 角色选择                 |
| `GET`      | `/yggc/cancel`                      | 取消授权                        |

### 支持的 Scopes（作用域）

| Scope                             | 说明                        |
| --------------------------------- | ------------------------- |
| `openid`                          | 读取用户身份标识符（sub）            |
| `profile`                         | 读取用户昵称和头像                 |
| `email`                           | 读取用户邮箱及验证状态               |
| `offline_access`                  | 保持已授予的访问权限（Refresh Token） |
| `Yggdrasil.PlayerProfiles.Read`   | 读取名下所有角色的档案               |
| `Yggdrasil.PlayerProfiles.Select` | 读取指定角色的档案（触发角色选择页）        |
| `Yggdrasil.Server.Join`           | 使用选定角色加入多人游戏              |

***

## 🏗️ 构建系统说明

本项目使用 **nano** 作为构建工具（基于 Rust 的 Blessing Skin 插件打包工具），前端资源使用 **Rollup + Svelte + TypeScript** 编译。

### 本地 WSL 编译步骤

#### 前置条件

确保你的 WSL 环境（Ubuntu/Debian）已安装以下工具：

```bash
# Node.js >= 16, pnpm >= 8
curl -fsSL https://fnm.vercel.app/install | bash
source ~/.bashrc
fnm install 20
npm install -g pnpm@8

# Rust 工具链（如需从源码编译 nano）
curl --proto '=https' --tlsv1.2 -sSf https://sh.rustup.rs | sh
source ~/.cargo/env
```

#### 编译流程

```bash
# 1. 进入项目根目录
cd /path/to/blessing-skin-plugins

# 2. 安装前端依赖
pnpm install

# 3. 编译前端资源（TypeScript/Svelte → JS）
pnpm run build
# 或开发模式（监听文件变化）
pnpm run dev

# 4. 下载或编译 nano 构建工具
# 方式 A：直接下载预编译版本（推荐）
curl -fSL $(curl -s https://api.github.com/repos/graytoowolf/nano/releases/latest \
  | grep -o '"browser_download_url": "[^"]*"' \
  | head -1 | cut -d'"' -f4) -o nano
chmod +x ./nano

# 方式 B：如果仓库中有 download-nano.ps1，可用以下方式：
# 需要 GITHUB_TOKEN 环境变量
pwsh -File download-nano.ps1

# 5. 使用 nano 打包所有插件
./nano

# 输出目录中会包含编译后的插件包
```

#### 仅编译单个插件的前端资源

如果你只想为 `yggdrasil-standalone` 编译前端资源而不打包全部插件：

```bash
cd /path/to/blessing-skin-plugins

# 安装依赖
pnpm install

# 全局构建（会编译 plugins/* 下所有有 TS/Svelte 文件的插件）
pnpm run build

# 检查编译结果
ls -la plugins/yggdrasil-standalone/assets/
# 应该看到 config.js 和 dnd.js（由 .ts 编译而来）
```

#### CI/CD 流程（参考 .github/workflows/）

```
Push to master
    │
    ├─► CI.yml ──────────────────────┐
    │   ├─ PHP Linting (php-cs-fixer) │
    │   └─ Frontend Lint (tsc)        │
    │                                   │
    └─► Publish.yml ─────────────────┘
        ├─ Checkout code
        ├─ Setup Node.js 16 + pnpm 8
        ├─ Download nano (构建工具)
        ├─ Build (./nano)
        └─ Publish
            ├─ Push to graytoowolf/plugins-dist
            └─ Upload to Qiniu CDN
            └─ Purge jsDelivr CDN cache
```

***

## 🔍 详细日志（可选）

如需调试问题，可以在 `.env` 中开启详细日志：

```env
YGG_VERBOSE_LOG=true
YGG_VERBOSE_LOG_DAYS=7
```

开启后：

- 日志写入 `storage/logs/yggdrasil.log`
- 后台管理菜单会出现「Yggdrasil API 访问日志」入口
- 所有 Yggdrasil API 请求都会被记录（含 IP、参数、时间等）

***

## ⚙️ 从 yggdrasil-connect 迁移

如果你正在使用 `yggdrasil-connect` 插件（依赖 Janus），迁移到本插件的步骤：

1. **禁用** `yggdrasil-connect` 插件
2. **安装并启用** `yggdrasil-standalone`
3. 数据库表（`uuid`、`ygg_log`、`code_id_to_uuid`）**完全通用**，无需迁移
4. 配置项大部分兼容，唯一区别是**不再需要填写 Janus URL**
5. 如果之前设置了 `PASSPORT_PERSONAL_ACCESS_CLIENT_ID`，**继续有效**

> 注意：由 Janus 签发的 Access Token（包含 `iss` 声明的）在本插件中将无法被刷新。用户需要重新登录以获取新格式的令牌。

***

## 🐛 故障排除

| 问题                    | 解决方案                                           |
| --------------------- | ---------------------------------------------- |
| 启动器报「无法连接到服务器」        | 检查站点是否可通过 HTTPS 访问，API 地址是否正确                  |
| 登录提示「无效的 AccessToken」 | 检查 `PASSPORT_PERSONAL_ACCESS_CLIENT_ID` 是否正确设置 |
| 材质无法加载                | 检查「额外皮肤白名单域名」是否包含你的域名                          |
| 角色选择页面无角色             | 用户需要在皮肤站先创建至少一个角色                              |
| Discovery 端点返回 404    | 确认插件已启用且路由正常注册                                 |
| ID Token 验证失败         | 检查站点 URL (`site_url`) 配置是否与实际访问地址一致            |

***

## 📄 许可证

MIT License

Copyright (c) 2025-present. Based on [yggdrasil-connect](https://github.com/bs-community/blessing-skin-plugins/tree/master/plugins/yggdrasil-connect).
