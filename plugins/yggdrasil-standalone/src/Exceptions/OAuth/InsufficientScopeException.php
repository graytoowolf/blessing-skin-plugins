<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\OAuth;

class InsufficientScopeException extends OAuthException
{
    protected string $error = 'insufficient_scope';
    protected string $error_description = 'Insufficient scope';
    protected int $statusCode = 403;
}
