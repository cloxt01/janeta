<?php

namespace App\\Http\\Requests\\Api\\V1;

use Illuminate\\Foundation\\Http\\FormRequest;
use Illuminate\\Validation\\Rule;

class IndexAutoProvisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'serial_number' => ['sometimes', 'nullable', 'string', 'min:8', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'status' => ['sometimes', 'nullable', Rule::in([
                'waiting_autofind',
                'matched',
                'processing',
                'completed',
                'failed',
                'cancelled',
            ])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ];
    }
}
