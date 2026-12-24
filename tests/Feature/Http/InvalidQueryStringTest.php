<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\TestCase;

final class InvalidQueryStringTest extends TestCase
{
    /**
     * @return array<string,array{string}>
     */
    public static function invalidUtf8Urls(): array
    {
        return [
            'キーワード' => ['/?keyword=%FF%FE'],
            '途中で切れた日本語' => ['/?paks[64]=1&keyword=%E6%96%B0%E5%B9'],
            '絞り込みの値' => ['/?paks[64]=%FF'],
            '絞り込みのキー' => ['/?sites[%FF]=1'],
        ];
    }

    #[DataProvider('invalidUtf8Urls')]
    public function test_invalid_utf8_url_is_redirected_to_the_top_page(string $url): void
    {
        $this->get($url)->assertRedirect('/');
    }

    public function test_valid_japanese_url_is_not_redirected(): void
    {
        $this->get('/?keyword=%E6%96%B0%E5%B9%B9%E7%B7%9A%E3%80%80N700&paks[64]=false')->assertOk();
    }
}
