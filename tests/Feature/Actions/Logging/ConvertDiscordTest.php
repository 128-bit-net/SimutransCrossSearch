<?php

declare(strict_types=1);

namespace Tests\Feature\Actions\Logging;

use App\Actions\Logging\ConvertDiscord;
use App\Actions\Logging\SecretScrubber;
use Illuminate\Support\Facades\Config;
use MarvinLabs\DiscordLogger\Discord\Message;
use Tests\Feature\TestCase;

/**
 * C3 / B4: Discord 送出経路の全体（addMessageContent + addMessageStacktrace）を通して
 * 機密値が漏れないこと。
 */
final class ConvertDiscordTest extends TestCase
{
    public function test_stacktrace_is_extracted_even_though_context_gets_scrubbed(): void
    {
        Config::set('services.notion.secret', 'ntn_supersecret');

        $convertDiscord = new ConvertDiscord(app('config'), new SecretScrubber);
        $message = Message::make();

        $this->callProtected($convertDiscord, 'addMessageContent', [$message, $this->record()]);

        // スタックトレースが取得・添付されていること（先に scrub していたら null になっていたはず）。
        $this->assertNotNull($message->file);
        $this->assertStringNotContainsString('ntn_supersecret', (string) ($message->content ?? ''));
    }

    public function test_inherited_add_message_stacktrace_does_not_overwrite_with_raw_trace(): void
    {
        $convertDiscord = new ConvertDiscord(app('config'), new SecretScrubber);
        $message = Message::make();
        $message->file('[REDACTED-SENTINEL]', 'f.txt');

        // 親クラスの addMessageStacktrace が未伏字化の生トレースで上書きしないこと（no-op であること）。
        $this->callProtected($convertDiscord, 'addMessageStacktrace', [$message, $this->record()]);

        $this->assertSame('[REDACTED-SENTINEL]', $message->file['contents']);
    }

    public function test_exception_fits_within_discord_limits_when_logged_through_the_stack_with_daily(): void
    {
        // stack では daily の伏字化プロセッサが Discord にも効き、例外は長い文字列になって届く。
        // Discord は上限を超えた埋め込みを 400 で拒否するので、切らないと通知が1件も届かない。
        $record = $this->record();
        $record['message'] = str_repeat('長い題名', 100)."\n".str_repeat('長い説明', 1000);
        $record['context'] = ['exception' => str_repeat('#0 /path/to/file.php(12): 例外のトレース', 200)]
            + array_fill_keys(['a', 'b', 'c', 'd', 'e', 'f'], str_repeat('x', 2000));

        $message = Message::make();
        $this->callProtected(new ConvertDiscord(app('config'), new SecretScrubber), 'addMessageContent', [$message, $record]);

        $embed = $message->toArray()['embeds'][0];
        $this->assertStringStartsWith('#0 /path/to/file.php', $embed['fields'][0]['value']);
        $this->assertLessThanOrEqual(256, mb_strlen((string) $embed['title']));
        $total = mb_strlen($embed['title'].$embed['description']);
        foreach ($embed['fields'] as $field) {
            $this->assertLessThanOrEqual(1024, mb_strlen((string) $field['value']));
            $total += mb_strlen($field['name'].$field['value']);
        }

        $this->assertLessThanOrEqual(6000, $total);
    }

    private function record(): array
    {
        return [
            'datetime' => new \DateTime,
            'level_name' => 'ERROR',
            'message' => 'sync failed with ntn_supersecret',
            'context' => [
                'exception' => new \RuntimeException('boom'),
            ],
        ];
    }

    private function callProtected(object $object, string $method, array $args): mixed
    {
        $reflectionMethod = new \ReflectionMethod($object, $method);

        return $reflectionMethod->invoke($object, ...$args);
    }
}
