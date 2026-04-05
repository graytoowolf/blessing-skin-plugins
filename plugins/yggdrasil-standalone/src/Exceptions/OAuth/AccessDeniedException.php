<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\OAuth;

class AccessDeniedException extends OAuthException
{
    protected string $error = 'access_denied';
    protected string $error_description = 'Access denied';
    protected int $statusCode = 403;
}
