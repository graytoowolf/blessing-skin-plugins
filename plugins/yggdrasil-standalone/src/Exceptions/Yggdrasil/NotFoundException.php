<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil;

class NotFoundException extends YggdrasilException
{
    protected string $error = 'NotFoundException';
    protected string $error_description = 'Resource not found';
    protected int $statusCode = 404;
}
