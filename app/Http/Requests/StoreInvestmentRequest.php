<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Support\Money;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use InvalidArgumentException;

class StoreInvestmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'asset_type' => ['required', 'string', 'max:60'],
            'institution' => ['nullable', 'string', 'max:100'],
            'amount' => [
                'required',
                'string',
                function (string $attribute, mixed $value, Closure $fail): void {
                    try {
                        if (Money::toCents((string) $value) <= 0) {
                            $fail('O valor do aporte deve ser maior que zero.');
                        }
                    } catch (InvalidArgumentException) {
                        $fail('Informe um valor monetário válido (ex: 500,00).');
                    }
                },
            ],
            'date' => ['required', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string', 'max:500'],
            'sync_monthly' => ['nullable', 'boolean'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
        ];
    }
}
