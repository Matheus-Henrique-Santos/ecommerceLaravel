<?php

namespace App\Http\Requests\Site;

use App\Enums\ContactSubject;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => Str::lower(trim((string) $this->input('email'))),
            'message' => trim((string) $this->input('message')),
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'max:255', 'email:rfc'],
            'subject' => ['required', Rule::enum(ContactSubject::class)],
            'order_number' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Informe seu nome.',
            'name.max' => 'O nome pode ter no máximo 120 caracteres.',
            'email.required' => 'Informe um e-mail para a resposta.',
            'email.email' => 'Digite um e-mail válido, como nome@exemplo.com.',
            'email.max' => 'O e-mail pode ter no máximo 255 caracteres.',
            'subject.required' => 'Escolha o assunto.',
            'subject.enum' => 'Escolha um dos assuntos da lista.',
            'order_number.max' => 'O número do pedido pode ter no máximo 40 caracteres.',
            'message.required' => 'Escreva sua mensagem.',
            'message.min' => 'Conte um pouco mais: a mensagem precisa de pelo menos 10 caracteres.',
            'message.max' => 'A mensagem pode ter no máximo 2.000 caracteres.',
        ];
    }
}
