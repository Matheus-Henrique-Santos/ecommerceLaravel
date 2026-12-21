{{-- The button that was pressed may be gone after the action, so the focus goes to the result. --}}
@if ($notice !== '')
    <p class="admin-notice" role="status" tabindex="-1" wire:key="feedback-{{ $feedbackTurn }}" x-data x-init="$el.focus()">{{ $notice }}</p>
@elseif ($problem !== '')
    <p class="checkout-alert" role="alert" tabindex="-1" wire:key="feedback-{{ $feedbackTurn }}" x-data x-init="$el.focus()">{{ $problem }}</p>
@endif
