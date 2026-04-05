<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\OAuth;

class InvalidScopeException extends OAuthException
{
    protected string $error = 'invalid_scope';
    protected string $error_description = 'Invalid scope';
    protected int $statusCode = 400;
}
