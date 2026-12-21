<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * The answer to the last action of a back office screen, drawn by
 * livewire/admin/partials/feedback.blade.php. The counter makes each answer a new element
 * of the page: the same text twice still takes the focus and is announced again.
 */
trait ShowsFeedback
{
    public string $notice = '';

    public string $problem = '';

    #[Locked]
    public int $feedbackTurn = 0;

    protected function say(string $message): void
    {
        [$this->notice, $this->problem] = [$message, ''];
        $this->feedbackTurn++;
    }

    protected function complain(string $message): void
    {
        [$this->notice, $this->problem] = ['', $message];
        $this->feedbackTurn++;
    }
}
