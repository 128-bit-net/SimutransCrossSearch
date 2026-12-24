<?php

declare(strict_types=1);

namespace App\Rules;

use App\Actions\SearchPage\SplitKeyword;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * 検索は1語ごとに全記事の本文を走査するので、文字数とは別に語数も制限する。
 */
final readonly class MaxSearchWords implements ValidationRule
{
    public function __construct(private int $max) {}

    #[\Override]
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && count((new SplitKeyword)($value)) > $this->max) {
            $fail('validation.max_search_words')->translate(['max' => $this->max]);
        }
    }
}
