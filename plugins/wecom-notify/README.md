# WeCom Notify

Blessing Skin 插件：为外部程序提供统一的企业微信（WeCom）自建应用消息推送 HTTP API。外部调用方只需请求皮肤站的 API，无需自行保存 CorpID、Secret 或 AgentID。

## 功能

- `GET/POST /api/wecom/send` 推送 text / markdown / textcard 消息
- Bearer 认证（Header 优先），GET 兼容 `?key=` 查询参数
- Access Token 自动获取、缓存（提前 300 秒刷新）、失效自动重试一次
- 后台配置企业微信凭证，Secret 加密存储、API Key 只存哈希
- 内置限流（每 API Key 30 次/分钟，叠加宿主 IP 限流 60 次/分钟）
- `GET /api/wecom/health` 公开健康检查

## 安装

将 `wecom-notify` 目录放入皮肤站 `plugins/` 目录，然后在后台「插件管理」中启用。

## 配置

后台 → 插件管理 → WeCom Notify（或侧栏「企业微信通知」）：

1. 填写 CorpID、Secret、AgentID
2. 点击「生成新的 API Key」——完整 Key 只显示一次
3. 按需设置默认接收人、默认消息类型、超时、是否允许 `@all`
4. 点击「测试推送」验证凭证

## API

认证（二选一，Header 优先）：

```http
Authorization: Bearer YOUR_API_KEY
```

```text
GET /api/wecom/send?key=YOUR_API_KEY&content=Hello
```

### 文本（GET）

```bash
curl -G "https://skin.example.com/api/wecom/send" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  --data-urlencode "msgtype=text" \
  --data-urlencode "content=Minecraft服务器启动成功" \
  --data-urlencode "touser=@all"
```

### Markdown（POST）

```bash
curl -X POST "https://skin.example.com/api/wecom/send" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"msgtype":"markdown","content":"## 服务器通知\n服务器启动成功","touser":"@all"}'
```

### 文本卡片（POST）

```bash
curl -X POST "https://skin.example.com/api/wecom/send" \
  -H "Authorization: Bearer YOUR_API_KEY" \
  -H "Content-Type: application/json" \
  -d '{"msgtype":"textcard","title":"服务器异常","description":"请及时处理","url":"https://example.com/status","btntxt":"查看详情"}'
```

### 响应

```json
{
  "code": 0,
  "message": "发送成功",
  "data": { "msgid": "..." }
}
```

HTTP 状态码：200 成功 / 400 参数错误 / 401 认证失败 / 403 未启用或禁止 @all / 413 请求体过大 / 429 限流 / 502 企业微信业务错误（`data.errcode` 为企业微信错误码）/ 504 上游超时。

### 参数

| 参数 | 必填 | 说明 |
|------|------|------|
| `msgtype` | 否 | `text`/`markdown`/`textcard`，默认取后台配置 |
| `content` | text/markdown 必填 | 正文 |
| `title`/`description`/`url` | textcard 必填 | `url` 仅允许 `https://` |
| `btntxt` | 否 | 卡片按钮文字 |
| `touser` | 否 | 成员 ID，多个用 `|` 分隔，或 `@all`（需后台允许） |

不允许传入 `corpid`、`corpsecret`、`agentid`、`access_token`。POST 请求体上限 64 KB。

## 安全提示

- 正式部署请使用 HTTPS
- `key` 查询参数可能进入访问日志，建议生产环境使用 Bearer Header
- API Key 为 256-bit 随机值，仅显示一次，只保存哈希

## 卸载

后台插件管理中删除即可，不影响宿主数据。
