<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\OAuth;

class InvalidTokenException extends OAuthException
{
    protected string $error = 'invalid_token';
    protected string $error_description = 'Invalid token';
    protected int $statusCode = 401;
}
