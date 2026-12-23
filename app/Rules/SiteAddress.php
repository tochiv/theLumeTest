<?php

namespace App\Rules;

use App\Parsing\Domain;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

final class SiteAddress implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value) || Domain::normalize($value) === null) {
            $fail('validation.site_address')->translate();
        } elseif (Domain::isPage($value)) {
            // От «vk.com/severveter» остался бы домен всей соцсети, и упоминанием бренда стала бы любая ссылка на неё.
            $fail('validation.site_page')->translate();
        }
    }
}
