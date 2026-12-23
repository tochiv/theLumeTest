<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StartMeasurementRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'key' => ['nullable', 'string', 'max:100'],
        ];
    }
}
