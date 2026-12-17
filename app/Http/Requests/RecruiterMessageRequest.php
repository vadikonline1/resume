<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Mesajul trimis prin formularul de pe pagina publică a recrutorului.
 */
class RecruiterMessageRequest extends FormRequest
{
    protected $errorBag = 'recruiter-message';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email', 'max:190'],
            'body' => ['required', 'string', 'min:10', 'max:3000'],
            // Capcană pentru roboți: câmp ascuns, trebuie să rămână gol.
            'website' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'name' => __('your name'),
            'email' => __('your email'),
            'body' => __('message'),
        ];
    }

    protected function getRedirectUrl(): string
    {
        return parent::getRedirectUrl().'#message';
    }
}
