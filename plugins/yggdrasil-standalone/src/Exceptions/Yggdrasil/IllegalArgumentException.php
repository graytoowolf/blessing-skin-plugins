<?php

namespace LittleSkin\YggdrasilStandalone\Exceptions\Yggdrasil;

class IllegalArgumentException extends YggdrasilException
{
    protected string $error = 'IllegalArgumentException';
    protected string $error_description = 'Illegal argument';
    protected int $statusCode = 400;
}
