<?php

namespace App\ValueObjects;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * Immutable amount of Brazilian Real stored in cents, so arithmetic never
 * goes through floats.
 */
final readonly class Money implements JsonSerializable, Stringable
{
    private function __construct(public int $cents)
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Money cannot be negative.');
        }
    }

    public static function fromCents(int $cents): self
    {
        return new self($cents);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    public function add(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function multiply(int $factor): self
    {
        if ($factor < 0) {
            throw new InvalidArgumentException('Money cannot be multiplied by a negative factor.');
        }

        return new self($this->cents * $factor);
    }

    /**
     * @throws InvalidArgumentException when the result would be negative
     */
    public function subtract(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    /**
     * Share of this amount, rounded down to the cent so a discount never
     * exceeds the advertised percentage.
     */
    public function percentage(int $percent): self
    {
        if ($percent < 0 || $percent > 100) {
            throw new InvalidArgumentException('Percentage must be between 0 and 100.');
        }

        return new self(intdiv($this->cents * $percent, 100));
    }

    public function min(self $other): self
    {
        return $this->cents <= $other->cents ? $this : $other;
    }

    public function isLessThan(self $other): bool
    {
        return $this->cents < $other->cents;
    }

    public function equals(self $other): bool
    {
        return $this->cents === $other->cents;
    }

    public function isZero(): bool
    {
        return $this->cents === 0;
    }

    /**
     * Formatted in Brazilian Real, e.g. "R$ 1.299,90".
     */
    public function format(): string
    {
        return 'R$ '.number_format($this->cents / 100, 2, ',', '.');
    }

    /**
     * Shape used by the API: the exact amount for clients that compute, and
     * the formatted one for clients that only display.
     *
     * @return array{cents: int, formatted: string}
     */
    public function toArray(): array
    {
        return ['cents' => $this->cents, 'formatted' => $this->format()];
    }

    /**
     * @return array{cents: int, formatted: string}
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    public function __toString(): string
    {
        return $this->format();
    }
}
