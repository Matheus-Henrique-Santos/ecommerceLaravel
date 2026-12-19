<?php

namespace App\Livewire\Concerns;

/**
 * Livewire keeps the validation errors between requests. The browser already hides the message
 * of a field once it is corrected (public/js/form-errors.js); without this, any other action of
 * the page, such as applying a coupon, would show it again for a value that was already changed.
 */
trait ForgetsErrorsOfEditedFields
{
    public function updated(string $property): void
    {
        $this->resetErrorBag($property);
    }
}
