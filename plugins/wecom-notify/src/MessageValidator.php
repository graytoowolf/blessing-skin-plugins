<?php

namespace WeCom\Notify;

/**
 * Validates normalized message parameters before anything is sent
 * to the WeCom API.
 */
class MessageValidator
{
    public const MSGTYPES = ['text', 'markdown', 'textcard'];

    /** Maximum body size accepted on POST, 64 KB. */
    public const MAX_BODY_BYTES = 65536;

    public const MAX_CONTENT_LENGTH = 4096;

    public const MAX_TOUSER_LENGTH = 1000;

    protected bool $allowAll;

    public function __construct(?bool $allowAll = null)
    {
        $this->allowAll = $allowAll ?? filter_var(option('wecom-notify.allow_all', false), FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * @param  array  $data  normalized request data
     * @return array list of error messages (empty means valid)
     */
    public function validate(array $data): array
    {
        $errors = [];

        // --- msgtype ---
        if (isset($data['msgtype']) && !in_array($data['msgtype'], self::MSGTYPES, true)) {
            $errors[] = 'msgtype 参数无效，只允许 text、markdown、textcard';

            return $errors; // further validation depends on a known type
        }

        // --- touser ---
        if (isset($data['touser']) && $data['touser'] !== '') {
            $touser = (string) $data['touser'];

            if (strlen($touser) > self::MAX_TOUSER_LENGTH) {
                $errors[] = 'touser 参数过长';
            }

            if ($this->containsAll($touser) && !$this->allowAll) {
                $errors[] = '当前配置不允许向 @all 发送消息';
            }
        }

        // --- per-type rules ---
        switch ($data['msgtype'] ?? null) {
            case 'text':
            case 'markdown':
                $content = trim((string) ($data['content'] ?? ''));
                if ($content === '') {
                    $errors[] = 'content 参数不能为空';
                } elseif (strlen($content) > self::MAX_CONTENT_LENGTH) {
                    $errors[] = 'content 参数过长（超过 4096 字节）';
                }

                break;

            case 'textcard':
                foreach (['title', 'description', 'url'] as $field) {
                    if (trim((string) ($data[$field] ?? '')) === '') {
                        $errors[] = "$field 参数不能为空";
                    }
                }

                $url = (string) ($data['url'] ?? '');
                if ($url !== '' && !str_starts_with(strtolower($url), 'https://')) {
                    $errors[] = 'textcard 的 url 只允许 https:// 开头的地址';
                }

                if (isset($data['btntxt']) && strlen((string) $data['btntxt']) > 24) {
                    $errors[] = 'btntxt 参数过长（超过 24 字节）';
                }

                break;

            default:
                $errors[] = 'msgtype 参数无效，只允许 text、markdown、textcard';

                break;
        }

        // Reject well-known WeCom payloads a caller must never control.
        foreach (['corpid', 'corpsecret', 'agentid', 'access_token'] as $forbidden) {
            if (isset($data[$forbidden])) {
                $errors[] = "不允许调用方传入 $forbidden 参数";
            }
        }

        return $errors;
    }

    public function isAllowAll(): bool
    {
        return $this->allowAll;
    }

    protected function containsAll(string $touser): bool
    {
        foreach (explode('|', $touser) as $recipient) {
            if (trim($recipient) === '@all') {
                return true;
            }
        }

        return false;
    }
}
