<?php

namespace WeCom\Notify;

use RuntimeException;

/**
 * Thrown when the WeCom (qyapi) API returns a business error,
 * times out, or is otherwise unreachable.
 */
class WeComClientException extends RuntimeException
{
    public const RETRY_NONE = 0;

    /** Token is (probably) expired/invalid; caller should refresh it once and retry. */
    public const RETRY_REFRESH_TOKEN = 1;

    protected int $httpStatus;

    protected ?int $errcode;

    protected ?string $errmsg;

    protected int $retryHint;

    public function __construct(
        string $message,
        int $httpStatus = 502,
        ?int $errcode = null,
        ?string $errmsg = null,
        int $retryHint = self::RETRY_NONE,
    ) {
        parent::__construct($message);

        $this->httpStatus = $httpStatus;
        $this->errcode = $errcode;
        $this->errmsg = $errmsg;
        $this->retryHint = $retryHint;
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    public function getErrcode(): ?int
    {
        return $this->errcode;
    }

    public function getErrmsg(): ?string
    {
        return $this->errmsg;
    }

    public function shouldRefreshToken(): bool
    {
        return $this->retryHint === self::RETRY_REFRESH_TOKEN;
    }

    public function toArray(): array
    {
        $data = [];

        if ($this->errcode !== null) {
            $data['errcode'] = $this->errcode;
        }

        if ($this->errmsg !== null && $this->errcode !== 40029 && $this->errcode !== 40001) {
            $data['errmsg'] = $this->errmsg;
        }

        return $data;
    }
}
