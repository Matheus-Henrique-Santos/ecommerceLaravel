<?php

namespace App\Payments;

/**
 * The provider answered but would not tell about the charge (unknown boleto,
 * key revoked or without the read scope). Trying again does not help until
 * someone fixes it, and it never means that the charge was not paid.
 */
final class ChargeLookupRefused extends PaymentGatewayUnavailable {}
