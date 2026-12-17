<?php

namespace App\Payments;

use RuntimeException;

/**
 * The provider answered the cancellation of a charge with a client error
 * other than "already cancelled or paid". Trying again would get the same
 * answer, so the job gives up and asks for a manual check.
 */
final class ChargeCancellationRefused extends RuntimeException {}
