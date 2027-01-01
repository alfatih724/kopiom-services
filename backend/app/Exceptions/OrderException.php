<?php

namespace App\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;

/** Aturan pesanan dilanggar; pesannya aman ditampilkan ke pengguna. */
class OrderException extends HttpException
{
    public function __construct(string $message, int $status = 409)
    {
        parent::__construct($status, $message);
    }
}
