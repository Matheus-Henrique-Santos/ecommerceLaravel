<?php

namespace App\Newsletter;

use DomainException;

/**
 * Why the newsletter does not go out now, in words for the back office.
 */
final class NewsletterNotDue extends DomainException {}
