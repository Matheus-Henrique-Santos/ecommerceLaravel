<?php

namespace App\Http\Requests\Site;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Newsletter sign-up from the footer, present on every storefront page.
 *
 * The field has its own name and error bag so a failed sign-up never fills
 * or flags the `email` field of the page the visitor is on (sign up, login,
 * contact).
 */
class NewsletterRequest extends FormRequest
{
    protected $errorBag = 'newsletter';

    protected function prepareForValidation(): void
    {
        $this->merge([
            'newsletter_email' => Str::lower(trim((string) $this->input('newsletter_email'))),
        ]);
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'newsletter_email' => ['required', 'string', 'max:255', 'email:rfc'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'newsletter_email.required' => 'Informe seu e-mail para receber a newsletter.',
            'newsletter_email.email' => 'Digite um e-mail válido, como nome@exemplo.com.',
            'newsletter_email.max' => 'O e-mail pode ter no máximo 255 caracteres.',
        ];
    }

    protected function getRedirectUrl(): string
    {
        return $this->redirector->getUrlGenerator()->previous().'#newsletter';
    }
}
