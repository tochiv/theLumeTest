<?php

namespace App\Http\Requests;

use App\Parsing\Domain;
use App\Rules\SiteAddress;
use Illuminate\Foundation\Http\FormRequest;

final class CreateProjectRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'brand' => ['required', 'string', 'max:255'],
            'domain' => ['required', 'string', 'max:255', new SiteAddress],
            'description' => ['nullable', 'string', 'max:2000'],
            'competitors' => ['nullable', 'array', 'max:20'],
            'competitors.*.name' => ['required', 'string', 'max:255', 'distinct:ignore_case'],
            'competitors.*.domain' => ['nullable', 'string', 'max:255', new SiteAddress],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['domain' => $this->toDomain($this->input('domain'))]);

        if (is_array($competitors = $this->input('competitors'))) {
            $this->merge(['competitors' => array_map($this->toCompetitor(...), $competitors)]);
        }
    }

    /** Конкурента можно передать просто названием. */
    private function toCompetitor(mixed $competitor): mixed
    {
        if (is_string($competitor)) {
            return ['name' => $competitor];
        }

        if (isset($competitor['domain'])) {
            $competitor['domain'] = $this->toDomain($competitor['domain']);
        }

        return $competitor;
    }

    /** «https://www.site.ru/» превращаем в «site.ru». Страницы и то, что на адрес не похоже, отсеет проверка. */
    private function toDomain(mixed $value): mixed
    {
        return is_string($value) && ! Domain::isPage($value) ? Domain::normalize($value) ?? $value : $value;
    }
}
