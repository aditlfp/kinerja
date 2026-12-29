<?php

namespace App\Http\Requests;

use App\Models\Kerjasama;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class KerjasamaRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array|string>
     */
    public function rules(): array
    {
        $unique = Rule::unique('kerjasamas', 'client_id');
        $agreement = $this->route('kerjasama');
        if ($agreement instanceof Kerjasama) {
            $unique->ignore($agreement);
        }

        return [
            'client_id' => ['bail', 'required', 'integer', 'exists:clients,id', $unique],
            'value' => ['required', 'string', 'max:255'],
            'experied' => ['required', 'date_format:Y-m-d'],
            'approve1' => ['required', 'string', 'max:255'],
            'approve2' => ['required', 'string', 'max:255'],
            'approve3' => ['required', 'string', 'max:255'],
        ] + self::capacityRules();
    }

    public function messages(): array
    {
        return [
            'client_id.unique' => 'Klien ini sudah memiliki kerja sama lain.',
            'client_id.exists' => 'Klien tidak ditemukan. Pilih klien yang tersedia.',
        ];
    }

    public static function capacityRules(): array
    {
        return [
            'cleaning_service_capacity' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
            'security_capacity' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2147483647'],
        ];
    }
}
