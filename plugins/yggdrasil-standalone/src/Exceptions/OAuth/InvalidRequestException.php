<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\OAuth;

class InvalidRequestException extends OAuthException
{
    protected string $error = 'invalid_request';
    protected string $error_description = 'Invalid request';
    protected int $statusCode = 400;
}
