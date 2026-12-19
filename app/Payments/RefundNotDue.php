<?php

namespace App\Payments;

use DomainException;

final class RefundNotDue extends DomainException
{
    public function __construct()
    {
        parent::__construct('Este pedido não tem valor a devolver.');
    }
}
