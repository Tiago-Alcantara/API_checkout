<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_email' => ['required', 'email', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.product_id' => ['required', 'integer', 'exists:products,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
            // Card number is used only to derive the last digit; never stored.
            'card_number' => ['required', 'string', 'regex:/^\d{13,19}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'card_number.regex' => 'The card number must contain 13 to 19 digits.',
        ];
    }
}
