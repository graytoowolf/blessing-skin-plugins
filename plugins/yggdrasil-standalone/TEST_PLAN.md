# yggdrasil-standalone 插件 OAuth / OpenID Connect 功能测试方案

> **重要说明**：yggdrasil-standalone 是一个 **OIDC Provider（服务端）**，而非 OAuth Client。它使用 Laravel Passport 作为底层框架，为 Minecraft 启动器和第三方应用提供 Yggdrasil Connect / OpenID Connect 认证服务。本测试方案从 **Provider 视角** 设计测试用例。

---

## 一、架构概览与角色定义

### 1.1 插件在 OAuth 2.0 / OIDC 中的角色

```
┌─────────────────────┐         ┌──────────────────────────┐
│   第三方应用/启动器    │         │   yggdrasil-standalone     │
│   (OAuth Client)     │         │   (OIDC Provider)          │
│                     │◄───────►│                          │
│  - HMCL / PCL2      │ 授权码流 │  - Laravel Passport       │
│  - 自建应用          │◄───────►│  - OIDC Discovery          │
│  - authlib-injector  │ Token 换取│  - JWKS Endpoint          │
│                     │◄───────►│  - UserInfo               │
└─────────────────────┘ UserInfo  └──────────────────────────┘
```

### 1.2 核心端点清单

| 端点 | 方法 | 用途 | 对应规范 |
|------|------|------|----------|
| `/.well-known/openid-configuration` | GET | OIDC Discovery 文档 | RFC 8414 |
| `/.well-known/jwks.json` | GET | JSON Web Key Set | RFC 7517 |
| `/oauth/authorize` | GET/POST | 授权端点（Laravel Passport 内置） | RFC 6749 §4.1.1 |
| `/oauth/token` | POST | 令牌端点（Laravel Passport 内置） | RFC 6749 §4.1.3 |
| `/yggc/callback` | GET/POST | 插件自定义授权回调（角色选择） | Yggdrasil Connect |
| `/yggc/cancel` | GET | 取消授权 | 自定义 |
| `/yggc/userinfo` | GET | UserInfo 端点 | OpenID Connect Core |
| `/api/yggdrasil` | GET | Hello 端点（Yggdrasil 元信息） | Yggdrasil Spec |
| `/api/yggdrasil/authserver/authenticate` | POST | 传统认证（用户名+密码） | Yggdrasil Spec |

### 1.3 支持的 Scopes（作用域）

| Scope | 说明 | 是否需角色选择 |
|-------|------|:---:|
| `openid` | 必须包含，标识 OIDC 流程 | 否 |
| `profile` | 获取用户昵称、头像 | 否 |
| `email` | 获取邮箱及验证状态 | 否 |
| `offline_access` | 获取 Refresh Token | 否 |
| `Yggdrasil.PlayerProfiles.Read` | 读取所有角色档案 | 否 |
| `Yggdrasil.PlayerProfiles.Select` | **触发角色选择页面** | ✅ 是 |
| `Yggdrasil.Server.Join` | 加入服务器权限 | 否 |

---

## 二、测试环境准备

### 2.1 基础环境要求

```bash
# 操作系统：Linux (Ubuntu 22.04+) / macOS / Windows (WSL2)
# PHP: >= 8.1
# Composer: >= 2.0
# Node.js: >= 16.x + pnpm >= 8
# 数据库: MySQL/MariaDB (不支持 PostgreSQL/SQLite)
# Web Server: Nginx/Apache + PHP-FPM
# HTTPS: 必须配置有效 SSL 证书
```

### 2.2 Blessing Skin Server 安装与配置

```bash
# 1. 克隆或下载 Blessing Skin Server
git clone https://github.com/bs-community/blessing-skin-server.git
cd blessing-skin-server

# 2. 安装依赖
composer install --no-dev

# 3. 配置 .env
cp .env.example .env
# 编辑 .env 设置数据库连接、站点 URL 等

# 4. 生成应用密钥
php artisan key:generate

# 5. 运行迁移
php artisan migrate

# 6. 创建管理员账号
php artisan blessing:create-admin

# 7. 生成 Passport OAuth 密钥（关键！）
php artisan passport:keys
# 验证文件已生成：
ls -la storage/oauth-private.key storage/oauth-public.key
```

### 2.3 插件安装与初始化

```bash
# 1. 将 yggdrasil-standalone 目录放入 plugins/
cp -r path/to/yggdrasil-standalone plugins/

# 2. 在后台启用插件（或通过命令）
php artisan plugin:enable yggdrasil-standalone

# 3. 创建 Personal Access Client（用于传统登录）
php artisan yggc:create-personal-access-client
# 记录返回的 Client ID

# 4. 配置 .env
echo "PASSPORT_PERSONAL_ACCESS_CLIENT_ID=<上一步的ID>" >> .env

# 5. （可选）修复 UUID 表
php artisan yggc:fix-uuid-table

# 6. 清除缓存
php artisan cache:clear
php artisan config:clear
php artisan route:clear
```

### 2.4 后台配置项检查

进入后台 → 插件管理 → **Yggdrasil Standalone** → 配置：

| 配置项 | 建议值 | 验证方法 |
|--------|--------|----------|
| UUID 生成算法 | v3 | 与离线 UUID 兼容 |
| 令牌暂时失效时间 | 259200 (3天) | - |
| 令牌完全失效时间 | 604800 (7天) | - |
| OpenSSL 私钥 | 已生成且显示「私钥有效」(绿色) | 点击「生成私钥」按钮 |
| 禁用 Auth Server | false（首次测试建议开启） | - |

### 2.5 测试数据准备

```sql
-- 在 MySQL 中执行以下操作：

-- 1. 创建测试用户（如果还没有）
INSERT INTO mcusers (email, password, nickname, score, permission, verified, created_at, updated_at)
VALUES ('test@example.com', '$2y$10$...', 'TestUser', 1000, 'user', 1, NOW(), NOW());

-- 2. 为测试用户创建角色
INSERT INTO mcplayers (uid, name, tid_skin, tid_cape, created_at, updated_at)
VALUES (LAST_INSERT_ID(), 'test_player', 0, 0, NOW(), NOW());

-- 3. 验证 UUID 表自动创建了记录
SELECT * FROM mcuuid WHERE pid = LAST_INSERT_ID();
```

### 2.6 测试工具准备

| 工具 | 用途 | 安装方式 |
|------|------|----------|
| **curl** | API 测试 | 系统自带 |
| **Postman** | 可视化 API 测试 | 官网下载 |
| **浏览器 DevTools** | 监控网络请求 | F12 |
| **jwt.io** | JWT Token 解析验证 | 在线访问 |
| **openssl** | RSA 密钥验证 | 系统自带 |
| **HMCL/PCL2** | 启动器集成测试 | 官网下载 |

### 2.7 测试用 OAuth Client 凭证

由于本插件是 Provider，你需要创建至少两个测试用的 OAuth Client：

**Client A — 用于标准 OIDC 流程测试**

```bash
# 通过 Passport 创建（或直接插入数据库）
php artisan passport:client \
  --password \
  --name="Test OIDC Client A" \
  --redirect-uri="https://example.com/callback"
# 记录 Client ID 和 Secret
```

**Client B — 用于 Yggdrasil Connect 流程测试**

```bash
# 使用 Personal Access Client（已在 2.3 步创建）
# Client ID = PASSPORT_PERSONAL_ACCESS_CLIENT_ID 的值
# Secret = 从 oauth_clients 表中查询
```

---

## 三、功能测试步骤

### 3.0 前置检查 — Discovery Document 测试

**目的**：验证 OIDC Provider 的基础元信息是否正确暴露。

**请求**：
```bash
curl -s https://your-site.com/.well-known/openid-configuration | python3 -m json.tool
```

**预期响应**：
```json
{
  "issuer": "https://your-site.com",
  "authorization_endpoint": "https://your-site.com/oauth/authorize",
  "token_endpoint": "https://your-site.com/oauth/token",
  "userinfo_endpoint": "https://your-site.com/yggc/userinfo",
  "jwks_uri": "https://your-site.com/.well-known/jwks.json",
  "scopes_supported": [
    "openid", "profile", "email", "offline_access",
    "Yggdrasil.PlayerProfiles.Read",
    "Yggdrasil.PlayerProfiles.Select",
    "Yggdrasil.Server.Join"
  ],
  "response_types_supported": ["code"],
  "grant_types_supported": ["authorization_code", "refresh_token"],
  "subject_types_supported": ["public"],
  "id_token_signing_alg_values_supported": ["RS256"]
}
```

**验证要点**：
- [ ] `issuer` 与实际站点 URL 一致
- [ ] 所有端点 URL 可访问
- [ ] `scopes_supported` 包含全部 7 个 scope
- [ ] `id_token_signing_alg_values_supported` 为 RS256

---

### 3.1 JWKS 端点测试

**目的**：验证公钥集是否可获取，用于客户端验证签名。

**请求**：
```bash
curl -s https://your-site.com/.well-known/jwks.json | python3 -m json.tool
```

**预期响应**：
```json
{
  "keys": [{
    "kty": "RSA",
    "alg": "RS256",
    "use": "sig",
    "kid": "<SHA256 hash>",
    "n": "...",
    "e": "AQAB"
  }]
}
```

**验证要点**：
- [ ] 返回单个 RSA 公钥
- [ ] `alg` 为 RS256
- [ ] `n` 和 `e` 字段存在且非空
- [ ] 使用此公钥能验证后续签发的 ID Token

---

### 3.2 Yggdrasil Hello 端点测试

**目的**：验证 Yggdrasil 服务端技术规范的兼容性。

**请求**：
```bash
curl -s https://your-site.com/api/yggdrasil | python3 -m json.tool
```

**预期响应**：
```json
{
  "meta": {
    "serverName": "Your Site Name",
    "implementationName": "Yggdrasil Standalone for Blessing Skin",
    "implementationVersion": "1.0.0",
    "feature.non_email_login": true,
    "feature.openid_configuration_url": "https://your-site.com/.well-known/openid-configuration"
  },
  "skinDomains": ["your-site.com", ...],
  "signaturePublickey": "-----BEGIN PUBLIC KEY-----\n...\n-----END PUBLIC KEY-----"
}
```

**验证要点**：
- [ ] HTTP 状态码 200
- [ ] `signaturePublickey` 是有效的 RSA-4096 公钥（PEM 格式）
- [ ] `feature.openid_configuration_url` 指向正确的 Discovery 端点
- [ ] `skinDomains` 包含当前域名

---

### 3.3a 发起 OAuth 授权流程测试（Authorization Code Grant）

#### 步骤 1：构建授权 URL 并访问

**请求**（在浏览器中打开或在终端模拟）：
```bash
# 构造授权 URL
AUTH_URL="https://your-site.com/oauth/authorize?\
client_id=${CLIENT_ID}&\
redirect_uri=https%3A%2F%2Fexample.com%2Fcallback&\
response_type=code&\
scope=openid+profile+email+offline_access+Yggdrasil.PlayerProfiles.Select&\
state=random_state_string_$(date +%s)"

echo "$AUTH_URL"
# 复制到浏览器中访问
```

**预期行为**：
- [ ] 如果未登录 → 重定向到登录页面
- [ ] 如果已登录 → 显示授权确认页面（Laravel Passport 内置）
- [ ] URL 参数完整保留（client_id, redirect_uri, scope, state）

#### 步骤 2：完成授权

**操作**：
1. 使用测试账号登录（如未登录）
2. 在授权页面点击「Authorize」或「授权」

**预期行为**：
- [ ] 如果 scope 不含 `Yggdrasil.PlayerProfiles.Select` → 直接重定向到 redirect_uri
- [ ] 如果 scope 含 `Yggdrasil.PlayerProfiles.Select` → 进入**角色选择页面** (`/yggc/callback`)
- [ ] 重定向 URL 包含 `code` 和 `state` 参数

#### 步骤 3a：角色选择流程（仅当有 PROFILE_SELECT scope 时）

**当授权回调到达 `/yggc/callback`（GET）时**：

**预期行为**：
- [ ] 显示角色选择下拉框
- [ ] 下拉框中列出该用户的全部可用角色
- [ ] 页面显示 OAuth Client 名称
- [ ] 有「取消」按钮

**提交选择**：
```bash
curl -X POST https://your-site.com/yggc/callback \
  -H "Cookie: <session_cookie>" \
  -d "code_id=<encrypted_code>&state=<state>&selectedProfile=<uuid>"
```

**预期结果**：
- [ ] 重定向到 `redirect_uri?code=<auth_code>&state=<state>`

#### 步骤 3b：取消授权

```bash
curl -X GET "https://your-site.com/yggc/cancel?code_id=<code_id>&state=<state>" \
  -H "Cookie: <session_cookie>"
```

**预期结果**：
- [ ] 重定向到 `redirect_uri?error=access_denied&error_description=...&state=<state>`
- [ ] Auth Code 被标记为 revoked

---

### 3.3b 令牌获取测试（Token Exchange）

**目的**：使用授权码换取 Access Token 和 Refresh Token。

**请求**：
```bash
curl -X POST https://your-site.com/oauth/token \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "grant_type=authorization_code&\
client_id=${CLIENT_ID}&\
client_secret=${CLIENT_SECRET}&\
redirect_uri=https://example.com/callback&\
code=${AUTH_CODE}"
```

**预期响应**：
```json
{
  "token_type": "Bearer",
  "expires_in": 259200,
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9...",
  "refresh_token": "def50200..."
}
```

**验证要点**：
- [ ] HTTP 状态码 200
- [ ] `token_type` 为 Bearer
- [ ] `expires_in` > 0 且 ≤ 259200（3天）
- [ ] `access_token` 是有效的 JWT（可在 jwt.io 解析）
- [ ] `refresh_token` 存在（当请求了 `offline_access` scope）
- [ ] Access Token 的 payload 中包含：
  - `jti`: Token ID（对应 `oauth_access_tokens` 表）
  - `aud`: Client ID
  - `sub`: 用户 UID
  - `scopes`: 请求的 scopes 数组

**JWT Payload 详细验证**：
```bash
# 解析 JWT（不验证签名，只查看内容）
echo "${ACCESS_TOKEN}" | cut -d'.' -f2 | base64 -d 2>/dev/null | python3 -m json.tool
```

**预期 payload 结构**：
```json
{
  "nbf": 1775400000,
  "exp": 1775660000,
  "iat": 1775400000,
  "jti": "53e8c...",
  "aud": ["3"],
  "sub": "2",
  "scopes": ["openid", "profile", "Yggdrasil.PlayerProfiles.Select", "Yggdrasil.Server.Join"]
}
```

---

### 3.3c UserInfo 端点测试

**目的**：使用 Access Token 获取用户信息。

**请求**：
```bash
curl -s https://your-site.com/yggc/userinfo \
  -H "Authorization: Bearer ${ACCESS_TOKEN}" | python3 -m json.tool
```

**预期响应（scope = openid + profile + email + PROFILE_SELECT）**：
```json
{
  "sub": "2",
  "nickname": "TestUser",
  "picture": "https://your-site.com/avatar/user/2",
  "email": "test@example.com",
  "email_verified": true,
  "selectedProfile": {
    "id": "f90fbf6991c749e99fd68083a29147bf",
    "name": "test_player"
  },
  "availableProfiles": [
    {"id": "f90fbf6991c749e99fd68083a29147bf", "name": "test_player"}
  ]
}
```

**验证矩阵**：

| 请求的 Scope | 返回的字段 |
|-------------|-----------|
| 仅 `openid` | 仅 `sub` |
| + `profile` | + `nickname`, `picture` |
| + `email` | + `email`, `email_verified` |
| + `PROFILE_SELECT` | + `selectedProfile` |
| + `PROFILE_READ` | + `availableProfiles` |

**逐一验证**：
- [ ] 无 token 或无效 token → 401 Unauthorized
- [ ] 只有 openid scope → 只返回 sub
- [ ] 有 profile scope → 返回 nickname 和 picture
- [ ] 有 email scope → 返回 email 和 email_verified=true
- [ ] 有 PROFILE_SELECT scope → 返回 selectedProfile（如果在授权时选择了角色）
- [ ] 有 PROFILE_READ scope → 返回 availableProfiles 列表
- [ ] CORS 头：`Access-Control-Allow-Origin: *`

---

### 3.3d Refresh Token 测试

**目的**：验证 Refresh Token 能否正常刷新 Access Token。

**请求**：
```bash
curl -X POST https://your-site.com/oauth/token \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "grant_type=refresh_token&\
client_id=${CLIENT_ID}&\
client_secret=${CLIENT_SECRET}&\
refresh_token=${REFRESH_TOKEN}"
```

**预期响应**：
```json
{
  "token_type": "Bearer",
  "expires_in": 259200,
  "access_token": "eyJ0eXAiOiJKV1QiLCJhbGciOiRSUzI1NiJ9...",
  "refresh_token": "def50200..."  // 可能是新的 refresh_token
}
```

**验证要点**：
- [ ] 新的 access_token 与之前不同
- [ ] 新 token 的 `iat` 更新为当前时间
- [ ] 原 access_token 应被 revoke（可通过 validate 接口验证）

---

### 3.3e 传统 Yggdrasil AuthServer 登录测试

**目的**：验证传统的用户名/密码登录方式（不经过 OAuth 流程）。

**请求**：
```bash
curl -X POST https://your-site.com/api/yggdrasil/authserver/authenticate \
  -H "Content-Type: application/json" \
  -d '{
    "username": "test@example.com",
    "password": "your_password",
    "clientToken": "test-client-token-001",
    "requestUser": true
  }'
```

**预期响应**：
```json
{
  "accessToken": "eyJ0eXAiOiJKV1QiLCJhbGciOiRSUzI1NiJ9...",
  "clientToken": "test-client-token-001",
  "selectedProfile": {
    "id": "f90fbf6991c749e99fd68083a29147bf",
    "name": "test_player"
  },
  "availableProfiles": [{
    "id": "f90fbf6991c749e99fd68083a29147bf",
    "name": "test_player"
  }],
  "user": {
    "id": "<user_uuid>",
    "properties": []
  }
}
```

**验证要点**：
- [ ] HTTP 状态码 200
- [ ] accessToken 是有效 JWT
- [ ] 当只有一个角色时，自动绑定 selectedProfile
- [ ] 当有多个角色但输入了角色名时，匹配对应角色
- [ ] requestUser=true 时返回 user 对象

---

## 四、异常场景测试

### 4.1 无效凭证测试

#### 4.1.1 无效 Client ID

```bash
curl -X POST https://your-site.com/oauth/token \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "grant_type=authorization_code&client_id=invalid_id&client_secret=x&code=y"
```

**预期**：HTTP 400/401 + 错误信息 `invalid_client`

#### 4.1.2 无效 Client Secret

```bash
curl -X POST https://your-site.com/oauth/token \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "grant_type=authorization_code&client_id=${VALID_CLIENT_ID}&client_secret=wrong_secret&code=y"
```

**预期**：HTTP 401 + 错误信息 `invalid_client`

#### 4.1.3 无效授权码

```bash
curl -X POST https://your-site.com/oauth/token \
  -H "Content-Type: application/x-www-form-urlencoded" \
  -d "grant_type=authorization_code&client_id=${VALID_CLIENT_ID}&client_secret=${VALID_SECRET}&code=fake_code"
```

**预期**：HTTP 400 + 错误信息 `invalid_grant`

### 4.2 用户拒绝授权测试

**操作**：在授权页面点击「取消」或访问 `/yggc/cancel`

**预期**：
- [ ] 重定向到 `redirect_uri?error=access_denied&...`
- [ ] Auth Code 被 revoke
- [ ] 无法使用被拒绝的 code 换取 token

### 4.3 过期授权码测试

```bash
# 1. 获取一个授权码（但不立即使用）
# 2. 等待过期（默认 60 秒，或修改 database/passesports.php 中的 AUTH_CODE_EXPIRES）
# 3. 尝试使用过期的 code

curl -X POST https://your-site.com/oauth/token \
  -d "grant_type=authorization_code&client_id=...&code=<expired_code>"
```

**预期**：HTTP 400 + `invalid_grant`

### 4.4 重复使用授权码测试

```bash
# 使用同一个 code 两次
curl -X POST ... # 第一次 → 成功
curl -X POST ... # 第二次 → 应失败
```

**预期**：第二次返回 `invalid_grant`（PKCE 保护或 code 单次使用限制）

### 4.5 过期 Access Token 测试

```bash
# 使用已过期的 access_token
curl -s https://your-site.com/yggc/userinfo \
  -H "Authorization: Bearer <expired_token>"
```

**预期**：HTTP 401 + `invalid_token`

### 4.6 无效 Scope 测试

**请求**：
```bash
curl -s "https://your-site.com/oauth/authorize?client_id=${CLIENT_ID}&scope=invalid_scope"
```

**预期**：错误提示 `Invalid scope requested`（由 `CheckIfScopeValid` 中间件拦截）

### 4.7 Refresh Token 过期测试

```bash
# 使用已完全过期的 refresh token（超过 ygg_token_expire_2 时间）
curl -X POST https://your-site.com/oauth/token \
  -d "grant_type=refresh_token&refresh_token=<fully_expired>"
```

**预期**：HTTP 400 + `invalid_grant`

### 4.8 网络异常模拟

**测试断网情况下的错误处理**：
- 断开网络后发起授权
- Token 请求超时
- UserInfo 请求失败

**预期**：
- [ ] 不泄露敏感信息
- [ ] 返回标准的 OAuth 错误格式
- [ ] 不崩溃（500 错误）

### 4.9 CSRF 保护测试

**验证 state 参数的作用**：
1. 发起授权时记录 `state` 值
2. 回调时篡改 `state` 值
3. 尝试用篡改后的 state 换取 token

**预期**：state 校验失败，拒绝授权

### 4.10 Redirect URI 不匹配测试

```bash
# 注册时的 redirect_uri: https://example.com/callback
# 但尝试使用不同的 uri:
curl -X POST https://your-site.com/oauth/token \
  -d "grant_type=authorization_code&redirect_uri=https://evil.com/callback&code=..."
```

**预期**：HTTP 400 + `invalid_grant`（URI 不匹配）

---

## 五、安全测试

### 5.1 HTTPS 强制验证

**测试**：
```bash
# 通过 HTTP（非 HTTPS）访问敏感端点
curl http://your-site.com/oauth/token ...
curl http://your-site.com/yggc/userinfo ...
```

**预期**：
- [ ] 生产环境应强制跳转到 HTTPS
- [ ] 或直接拒绝非 HTTPS 请求

### 5.2 敏感信息传输安全

**验证**：
- [ ] Authorization Header 中的 Bearer Token 仅通过 HTTPS 传输
- [ ] client_secret 在 Token 交换时通过 HTTPS POST body 传输
- [ ] 日志中不应记录完整的 token 值（检查 yggdrasil.log）
- [ ] 错误响应中不泄露 client_secret

### 5.3 Token 存储安全性

**验证**：
- [ ] `oauth_access_tokens` 表中的 token 已加密存储（Passport 默认行为）
- [ ] `oauth_auth_codes` 表中的 code 已加密存储
- [ ] `oauth_refresh_tokens` 表中的 refresh_token 已加密存储

```sql
-- 检查 token 存储
SELECT id, LEFT(id, 20) as jti_prefix, user_id, client_id, 
       LENGTH(access_token) as token_length 
FROM oauth_access_tokens ORDER BY id DESC LIMIT 5;
```

### 5.4 令牌签名验证

**验证 Access Token 签名**：
```bash
# 1. 获取 JWKS 公钥
JWKS=$(curl -s https://your-site.com/.well-known/jwks.json)

# 2. 获取公钥的 n 和 e 值
# 3. 在 jwt.io 上粘贴 Access Token
# 4. 验证签名是否匹配
```

**预期**：
- [ ] Token 签名算法为 RS256
- [ ] 签名验证通过
- [ ] `iss` 声明等于站点 URL
- [ ] `exp` 声明在未来
- [ ] `nbf` 声明在过去

### 5.5 权限范围最小化原则验证

**验证不同 scope 的 token 只能访问对应的资源**：
- [ ] 没有 `profile` scope 的 token 不能获取 nickname
- [ ] 没有 `email` scope 的 token 不能获取 email
- [ ] 没有 `PROFILE_SELECT` scope 的 token 不能获取 selectedProfile
- [ ] 没有 `SERVER_JOIN` scope 的 token 不能加入服务器

### 5.6 Rate Limiting 测试

**高频调用 authenticate 接口**：
```bash
for i in {1..5}; do
  curl -s -o /dev/null -w "%{http_code}\n" -X POST \
    https://your-site.com/api/yggdrasil/authserver/authenticate \
    -H "Content-Type: application/json" \
    -d '{"username":"test@example.com","password":"xxx","clientToken":"'$i'"}'
done
```

**预期**：
- [ ] 第 1 次成功（200）
- [ ] 第 2 次起在 `ygg_rate_limit` 毫秒内返回 403 ForbiddenOperationException

---

## 六、启动器集成测试

### 6.1 HMCL / PCL2 配置

1. 启动器设置 → 下载源管理 → 添加 authlib-injector
2. API 地址填入：`https://your-site.com/api/yggdrasil`
3. 测试连接

**预期**：
- [ ] 连接成功
- [ ] 自动发现服务器名称和皮肤域
- [ ] 显示「外置登录」选项

### 6.2 外置登录流程测试

1. 点击「外置登录」
2. 浏览器打开授权页面
3. 登录并授权
4. 选择角色
5. 回到启动器

**预期**：
- [ ] 启动器收到 Access Token
- [ ] 可以正常启动游戏
- [ ] 游戏内皮肤加载正常

### 6.3 服务器加入测试

1. 使用通过外置登录获得的 Token 加入服务器
2. 验证 SessionServer 的 hasJoined 接口

**预期**：
- [ ] 服务器允许加入
- [ ] 角色信息正确传递给服务器

---

## 七、测试结果记录表

### 7.1 功能测试结果

| 编号 | 测试项 | 预期结果 | 实际结果 | 状态 | 备注 |
|------|--------|---------|---------|:----:|------|
| T01 | Discovery Document | 返回完整 OIDC 元信息 | | ⬜ | |
| T02 | JWKS 端点 | 返回 RSA 公钥 | | ⬜ | |
| T03 | Hello 端点 | 返回 Yggdrasil 元信息 | | ⬜ | |
| T04 | 授权 URL 构建 | 参数完整 | | ⬜ | |
| T05 | 未登录时授权 | 重定向到登录页 | | ⬜ | |
| T06 | 已登录时授权 | 显示授权页/角色选择页 | | ⬜ | |
| T07 | 授权同意 | 重定向含 code+state | | ⬜ | |
| T08 | 角色选择页面 | 显示可用角色列表 | | ⬜ | |
| T09 | 角色选择提交 | 重定向含 code+state | | ⬜ | |
| T10 | 取消授权 | 重定向含 error=access_denied | | ⬜ | |
| T11 | Code 换 Token | 返回 access_token + refresh_token | | ⬜ | |
| T12 | Token JWT 结构 | 包含 jti/aud/sub/scopes | | ⬜ | |
| T13 | UserInfo (openid only) | 仅返回 sub | | ⬜ | |
| T14 | UserInfo (+profile) | +nickname/picture | | ⬜ | |
| T15 | UserInfo (+email) | +email/email_verified | | ⬜ | |
| T16 | UserInfo (+PROFILE_SELECT) | +selectedProfile | | ⬜ | |
| T17 | UserInfo (+PROFILE_READ) | +availableProfiles | | ⬜ | |
| T18 | Refresh Token | 返回新 access_token | | ⬜ | |
| T19 | 传统 authenticate | 返回 accessToken+profiles | | ⬜ | |
| T20 | Token 验证 (validate) | 204 No Content | | ⬜ | |
| T21 | Token 吊销 (invalidate) | 204 No Content | | ⬜ | |
| T22 | 登出 (signout) | 204 No Content | | ⬜ | |

### 7.2 异常测试结果

| 编号 | 测试项 | 预期结果 | 实际结果 | 状态 | 备注 |
|------|--------|---------|---------|:----:|------|
| E01 | 无效 Client ID | 400/401 invalid_client | | ⬜ | |
| E02 | 无效 Client Secret | 401 invalid_client | | ⬜ | |
| E03 | 无效 Authorization Code | 400 invalid_grant | | ⬜ | |
| E04 | 用户拒绝授权 | error=access_denied | | ⬜ | |
| E05 | 过期 Authorization Code | 400 invalid_grant | | ⬜ | |
| E06 | 重复使用 Code | 400 invalid_grant | | ⬜ | |
| E07 | 过期 Access Token | 401 unauthorized | | ⬜ | |
| E08 | 无效 Scope | 400 invalid_scope | | ⬜ | |
| E09 | 过期 Refresh Token | 400 invalid_grant | | ⬜ | |
| E10 | State 参数篡改 | 授权失败 | | ⬜ | |
| E11 | Redirect URI 不匹配 | 400 invalid_grant | | ⬜ | |
| E12 | 高频请求限流 | 403 Forbidden | | ⬜ | |

### 7.3 安全测试结果

| 编号 | 测试项 | 预期结果 | 实际结果 | 状态 | 备注 |
|------|--------|---------|---------|:----:|------|
| S01 | HTTPS 强制 | 非 HTTPS 被拒绝/重定向 | | ⬜ | |
| S02 | Token 加密存储 | DB 中 token 已加密 | | ⬜ | |
| S03 | RS256 签名验证 | jwt.io 验证通过 | | ⬜ | |
| S04 | Scope 最小化 | 无对应 scope 返回无字段 | | ⬜ | |
| S05 | 日志脱敏 | 无完整 token 泄露 | | ⬜ | |
| S06 | CORS 配置 | userinfo 正确设置 CORS | | ⬜ | |

---

## 八、Postman Collection 参考

### 导入以下请求到 Postman

```json
{
  "info": {
    "name": "yggdrasil-standalone Test Suite",
    "schema": "https://schema.getpostman.com/json/collection/v2.1.0/collection.json"
  },
  "variable": [
    {
      "key": "base_url",
      "value": "https://your-site.com",
      "type": "string"
    },
    {
      "key": "client_id",
      "value": "{{CLIENT_ID}}",
      "type": "string"
    },
    {
      "key": "client_secret",
      "value": "{{CLIENT_SECRET}}",
      "type": "string"
    },
    {
      "key": "access_token",
      "value": "",
      "type": "string"
    }
  ],
  "item": [
    {
      "name": "1. Discovery",
      "item": [{
        "name": "OpenID Configuration",
        "request": {
          "method": "GET",
          "header": [],
          "url": "{{base_url}}/.well-known/openid-configuration"
        }
      }, {
        "name": "JWKS",
        "request": {
          "method": "GET",
          "header": [],
          "url": "{{base_url}}/.well-known/jwks.json"
        }
      }]
    },
    {
      "name": "2. Yggdrasil Hello",
      "item": [{
        "name": "Hello Endpoint",
        "request": {
          "method": "GET",
          "header": [],
          "url": "{{base_url}}/api/yggdrasil"
        }
      }]
    },
    {
      "name": "3. Authenticate (Traditional)",
      "item": [{
        "name": "Login with Password",
        "request": {
          "method": "POST",
          "header": [{"key": "Content-Type", "value": "application/json"}],
          "body": {
            "mode": "raw",
            "raw": "{\n  \"username\": \"{{email}}\",\n  \"password\": \"{{password}}\",\n  \"clientToken\": \"postman-test\",\n  \"requestUser\": true\n}"
          },
          "url": "{{base_url}}/api/yggdrasil/authserver/authenticate"
        },
        "event": [{
          "listen": "test",
          "script": {
            "exec": [
              "var jsonData = pm.response.json();",
              "pm.collectionVariables.set('access_token', jsonData.accessToken);",
              "pm.test('Status is 200', function () { pm.response.to.have.status(200); });",
              "pm.test('Has accessToken', function () { pm.expect(jsonData).to.have.property('accessToken'); });"
            ]
          }
        }]
      }]
    },
    {
      "name": "4. UserInfo",
      "item": [{
        "name": "Get User Info",
        "request": {
          "method": "GET",
          "header": [{"key": "Authorization", "value": "Bearer {{access_token}}"}],
          "url": "{{base_url}}/yggc/userinfo"
        }
      }]
    },
    {
      "name": "5. Validate & Revoke",
      "item": [{
        "name": "Validate Token",
        "request": {
          "method": "POST",
          "header": [{"key": "Content-Type", "value": "application/json"}],
          "body": {
            "mode": "raw",
            "raw": "{\n  \"accessToken\": \"{{access_token}}\"\n}"
          },
          "url": "{{base_url}}/api/yggdrasil/authserver/validate"
        }
      }, {
        "name": "Invalidate Token",
        "request": {
          "method": "POST",
          "header": [{"key": "Content-Type", "value": "application/json"}],
          "body": {
            "mode": "raw",
            "raw": "{\n  \"accessToken\": \"{{access_token}}\"\n}"
          },
          "url": "{{base_url}}/api/yggdrasil/authserver/invalidate"
        }
      }]
    }
  ]
}
```

---

## 九、快速 curl 测试脚本

保存以下脚本为 `test-yggc.sh`，一键运行核心测试：

```bash
#!/bin/bash
# ============================================================
# yggdrasil-standalone 快速测试脚本
# ============================================================

BASE_URL="${SITE_URL:-https://your-site.com}"
PASS=0
FAIL=0

green() { echo -e "\033[32m✅ $1\033[0m"; }
red() { echo -e "\033[31m❌ $1\033[0m"; }

test_endpoint() {
    local name="$1"
    local url="$2"
    local expected_status="$3"
    
    status=$(curl -s -o /dev/null -w "%{http_code}" "$url")
    
    if [ "$status" == "$expected_status" ]; then
        green "$name (HTTP $status)"
        PASS=$((PASS + 1))
    else
        red "$name (expected $expected_status, got $status)"
        FAIL=$((FAIL + 1))
    fi
}

echo "=========================================="
echo "  yggdrasil-standalone 快速测试"
echo "  Site: $BASE_URL"
echo "=========================================="
echo ""

echo "--- 1. 基础端点 ---"
test_endpoint "Discovery Document" "$BASE_URL/.well-known/openid-configuration" "200"
test_endpoint "JWKS" "$BASE_URL/.well-known/jwks.json" "200"
test_endpoint "Hello (Yggdrasil)" "$BASE_URL/api/yggdrasil" "200"

echo ""
echo "--- 2. 传统认证 ---"
AUTH_RESP=$(curl -s -X POST "$BASE_URL/api/yggdrasil/authserver/authenticate" \
  -H "Content-Type: application/json" \
  -d "{\"username\":\"$TEST_EMAIL\",\"password\":\"$TEST_PASS\",\"clientToken\":\"script-test\",\"requestUser\":true}")

if echo "$AUTH_RESP" | grep -q "accessToken"; then
    green "Authenticate (got token)"
    TOKEN=$(echo "$AUTH_RESP" | grep -o '"accessToken":"[^"]*"' | cut -d'"' -f4)
    PASS=$((PASS + 1))
else
    red "Authenticate failed"
    echo "  Response: $AUTH_RESP"
    FAIL=$((FAIL + 1))
fi

echo ""
echo "--- 3. Token 验证 ---"
test_endpoint "Validate Token" "$BASE_URL/api/yggdrasil/authserver/validate" "204"

echo ""
echo "--- 4. UserInfo ---"
UI_STATUS=$(curl -s -o /dev/null -w "%{http_code}" \
  -H "Authorization: Bearer $TOKEN" "$BASE_URL/yggc/userinfo")
if [ "$UI_STATUS" == "200" ]; then
    green "UserInfo (HTTP 200)"
    PASS=$((PASS + 1))
else
    red "UserInfo (expected 200, got $UI_STATUS)"
    FAIL=$((FAIL + 1))
fi

echo ""
echo "--- 5. Token 吊销 ---"
REVOKE_STATUS=$(curl -s -o /dev/null -w "%{http_code}" -X POST \
  "$BASE_URL/api/yggdrasil/authserver/invalidate" \
  -H "Content-Type: application/json" \
  -d "{\"accessToken\":\"$TOKEN\"}")
if [ "$REVOKE_STATUS" == "204" ]; then
    green "Invalidate Token (HTTP 204)"
    PASS=$((PASS + 1))
else
    red "Invalidate Token (expected 204, got $REVOKE_STATUS)"
    FAIL=$((FAIL + 1))
fi

echo ""
echo "=========================================="
echo "  结果: $PASS 通过, $FAIL 失败"
echo "=========================================="
```

**使用方法**：
```bash
chmod +x test-yggc.sh
export SITE_URL="https://mccs.miniskins.top"
export TEST_EMAIL="your@email.com"
export TEST_PASS="your_password"
./test-yggc.sh
```

---

## 十、常见问题排查指南

| 问题 | 可能原因 | 解决方法 |
|------|---------|----------|
| Discovery 返回 404 | 插件未启用或路由未注册 | 检查插件是否启用，清除路由缓存 |
| JWKS 返回空 | OAuth 密钥不存在 | 执行 `php artisan passport:keys` |
| authorize 报错 | Personal Access Client 未配置 | 执行 `php artisan yggc:create-personal-access-client` |
| Token 签名验证失败 | 公钥不匹配 | 重新生成 Passport keys |
| UserInfo 401 | Token 无效或缺少 openid scope | 检查 token 是否过期，是否包含 openid scope |
| 角色选择页空白 | 用户没有角色 | 先在皮肤站创建角色 |
| authenticate 500 | ygg_log 表结构不兼容 | 执行 `php artisan yggc:fix-uuid-table` |
| CORS 错误 | HandleCors 中间件未生效 | 检查中间件注册顺序 |
