<?php

namespace App\Http\Requests;

use App\Services\Payment\GatewayResult;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PaymentWebhookRequest extends FormRequest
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
            'order_id' => ['required', 'integer', 'exists:orders,id'],
            'status' => ['required', 'string', Rule::in([
                GatewayResult::STATUS_APPROVED,
                GatewayResult::STATUS_DECLINED,
            ])],
        ];
    }
}
