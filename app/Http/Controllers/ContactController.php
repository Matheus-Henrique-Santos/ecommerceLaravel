<?php

namespace App\Http\Controllers;

use App\Enums\ContactSubject;
use App\Enums\Role;
use App\Http\Requests\Site\ContactRequest;
use App\Models\User;
use App\Notifications\Site\ContactMessageReceived;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Notification;

class ContactController extends Controller
{
    public function create(): View
    {
        return view('site.contato', [
            'subjects' => ContactSubject::cases(),
        ]);
    }

    /**
     * The message is not stored: it is e-mailed to the store administrators
     * (queued, like the order alerts) with Reply-To set to the visitor.
     */
    public function store(ContactRequest $request): RedirectResponse
    {
        $data = $request->validated();

        Notification::send(
            User::query()->where('role', Role::Admin)->get(),
            new ContactMessageReceived(
                name: $data['name'],
                email: $data['email'],
                subject: ContactSubject::from($data['subject']),
                body: $data['message'],
                orderNumber: filled($data['order_number'] ?? null) ? trim($data['order_number']) : null,
            ),
        );

        return redirect()
            ->route('site.contato')
            ->with('contact_status', 'Mensagem enviada! Respondemos em até 1 dia útil no e-mail informado.');
    }
}
