<?php

namespace App\\Http\\Requests\\Api\\V1;

use Illuminate\\Foundation\\Http\\FormRequest;

class StoreAutoProvisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'serial_number' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'package_id' => ['required', 'integer', 'exists:olt_service_packages,id'],
            'customer_id' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9_.-]+$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'serial_number.required' => 'Serial Number wajib diisi.',
            'serial_number.regex' => 'Serial Number hanya boleh berisi huruf dan angka.',
            'package_id.exists' => 'Paket layanan tidak ditemukan.',
            'customer_id.regex' => 'Customer ID hanya boleh berisi huruf, angka, titik, garis bawah, dan tanda hubung.',
        ];
    }
}
