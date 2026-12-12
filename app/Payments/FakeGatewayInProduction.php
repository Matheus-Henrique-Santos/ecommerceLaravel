<?php

namespace App\Payments;

use LogicException;

/**
 * The fake driver approves whatever a correctly signed local webhook says,
 * so it must never take real orders. Thrown when it is configured with
 * APP_ENV=production.
 */
final class FakeGatewayInProduction extends LogicException
{
    public function __construct()
    {
        parent::__construct(
            'PAYMENT_GATEWAY=fake is for development and tests only and is refused with APP_ENV=production. '
            .'Configure a real payment gateway before going live.'
        );
    }
}
