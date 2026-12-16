<?php

namespace App\Payments;

use RuntimeException;

/**
 * The provider could not be reached or refused the request. The order is
 * kept: the customer can try to open the charge again from the order page.
 */
final class PaymentGatewayUnavailable extends RuntimeException {}
