<?php

declare(strict_types=1);

namespace Tests\Feature\Http;

use App\Providers\AppServiceProvider;
use Livewire\Livewire;
use Tests\Feature\TestCase;

final class SearchRateLimitTest extends TestCase
{
    public function test_page_views_and_screen_operations_are_counted_together(): void
    {
        for ($i = 1; $i < AppServiceProvider::SEARCHES_PER_MINUTE; $i++) {
            $this->get('/?keyword=bus')->assertOk();
        }

        // 中身が空なので検索はされないが、回数には数える。
        $this->postJson(Livewire::getUpdateUri(), [], ['X-Livewire' => 'true'])->assertNotFound();

        $this->postJson(Livewire::getUpdateUri(), [], ['X-Livewire' => 'true'])->assertTooManyRequests();
        $this->get('/?keyword=bus')
            ->assertTooManyRequests()
            ->assertSee('少し待ってから、もう一度お試しください。');
    }

    public function test_other_clients_and_the_feed_are_not_affected(): void
    {
        for ($i = 0; $i < AppServiceProvider::SEARCHES_PER_MINUTE; $i++) {
            $this->get('/')->assertOk();
        }

        $this->get('/')->assertTooManyRequests();
        $this->get('/feed')->assertOk();
        $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.7'])->get('/')->assertOk();

        $this->travel(61)->seconds();
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])->get('/')->assertOk();
    }

    public function test_one_request_cannot_carry_several_searches(): void
    {
        $component = ['snapshot' => '{}', 'updates' => [], 'calls' => []];

        $this->postJson(Livewire::getUpdateUri(), ['components' => [$component, $component]], ['X-Livewire' => 'true'])
            ->assertBadRequest();
    }
}
