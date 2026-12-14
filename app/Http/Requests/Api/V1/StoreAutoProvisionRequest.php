<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StoreAutoProvisionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'olt_id' => ['required', 'integer', 'exists:olts,id'],
            'serial_number' => ['required', 'string', 'min:8', 'max:32', 'regex:/^[A-Za-z0-9]+$/'],
            'description' => ['required', 'string', 'min:1', 'max:32', 'regex:/^[A-Za-z0-9_. -]+$/'],
            'package_id' => ['required', 'integer', 'exists:olt_service_packages,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'serial_number.required' => 'Serial Number wajib diisi.',
            'serial_number.regex' => 'Serial Number hanya boleh berisi huruf dan angka.',
            'olt_id.required' => 'OLT tujuan wajib dipilih.',
            'description.required' => 'Description ONT wajib diisi.',
            'description.regex' => 'Description hanya boleh berisi huruf, angka, spasi, titik, garis bawah, dan tanda hubung.',
            'package_id.exists' => 'Paket layanan tidak ditemukan.',
        ];
    }
}
