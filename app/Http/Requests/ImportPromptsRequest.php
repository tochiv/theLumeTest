<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ImportPromptsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'file' => ['required', 'file', 'extensions:txt', 'max:'.config('import.max_size_kb')],
        ];
    }
}
