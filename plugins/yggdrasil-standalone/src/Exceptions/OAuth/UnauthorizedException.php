<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\OAuth;

class UnauthorizedException extends OAuthException
{
    protected string $error = 'unauthorized';
    protected string $error_description = 'Unauthorized';
    protected int $statusCode = 401;
}
