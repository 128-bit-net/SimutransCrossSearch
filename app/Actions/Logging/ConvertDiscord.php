<?php

declare(strict_types=1);

namespace App\Actions\Logging;

use Illuminate\Contracts\Config\Repository;
use MarvinLabs\DiscordLogger\Converters\SimpleRecordConverter;
use MarvinLabs\DiscordLogger\Discord\Embed;
use MarvinLabs\DiscordLogger\Discord\Message;

final class ConvertDiscord extends SimpleRecordConverter
{
    /**
     * Discord の埋め込みの上限（題名256字、項目の値1024字、全体で6000字）。1つでも超えると
     * 400 で拒否され、通知が届かない。説明はライブラリが2000字までに切るので、
     * 項目を3つまでにすれば全体の上限にも収まる。
     */
    private const int MAX_EMBED_TITLE_LENGTH = 256;

    private const int MAX_EMBED_FIELD_LENGTH = 1024;

    private const int MAX_EMBED_FIELDS = 3;

    public function __construct(Repository $config, private readonly SecretScrubber $secretScrubber)
    {
        parent::__construct($config);
    }

    /**
     * @param  array{datetime:\DateTime,level_name:int,message:string,context:array<int|string,mixed>}  $record
     */
    #[\Override]
    protected function addMessageContent(Message $message, array $record): void
    {
        try {
            // context['exception'] が Throwable のままの状態で先に取得する。
            // scrubArray() は Throwable を文字列化してしまうため、先に呼ぶと取得できなくなる。
            $stacktrace = $this->getStacktrace($record);

            // Discord は外部サービスへ送出されるため、組み立て前に機密値を伏字化する。
            $record['message'] = $this->secretScrubber->scrub($record['message']);
            $record['context'] = $this->secretScrubber->scrubArray($record['context']);

            if ($stacktrace !== null) {
                $stacktrace = $this->secretScrubber->scrub($stacktrace);
            }

            if (! in_array($stacktrace, [null, '', '0'], true)) {
                $this->makeErrorMessage($message, $record, $stacktrace);
            } else {
                $this->makeInfoMesage($message, $record);
            }
        } catch (\Throwable $throwable) {
            report($throwable);
        }
    }

    /**
     * 親クラスの addMessageStacktrace は未伏字化の生スタックトレースで
     * $message->file を上書きしてしまうため、何もしないようにする
     * （伏字化済みのスタックトレースは addMessageContent 内で既に添付済み）。
     *
     * @param  array{datetime:\DateTime,level_name:int,message:string,context:array<int|string,mixed>}  $record
     */
    #[\Override]
    protected function addMessageStacktrace(Message $message, array $record): void
    {
        // no-op: see method docblock.
    }

    /**
     * @param  array{datetime:\DateTime,level_name:int,message:string,context:array<int|string,mixed>}  $record
     */
    private function makeErrorMessage(Message $message, array $record, string $stacktrace): void
    {
        $message
            ->content(sprintf(
                '[%s] %s: %s',
                $record['datetime']->format('Y-m-d H:i:s'),
                $record['level_name'],
                $record['message'],
            ))
            ->file($stacktrace, $this->getStacktraceFilename($record) ?? '');
    }

    /**
     * @param  array{datetime:\DateTime,level_name:int,message:string,context:array<int|string,mixed>}  $record
     */
    private function makeInfoMesage(Message $message, array $record): void
    {
        $embed = Embed::make();

        $rawMessages = explode("\n", $record['message']);

        $embed
            ->color($this->getRecordColor($record))
            ->title($this->limit(sprintf(
                '[%s] %s: %s',
                $record['datetime']->format('Y-m-d H:i:s'),
                $record['level_name'],
                array_shift($rawMessages),
            ), self::MAX_EMBED_TITLE_LENGTH));

        if ($rawMessages !== []) {
            $embed->description(implode("\n", $rawMessages));
        }

        foreach (array_slice($record['context'], 0, self::MAX_EMBED_FIELDS, true) as $key => $value) {
            if (! is_string($value) && ! is_numeric($value)) {
                $value = json_encode($value);
            }

            $embed->field((string) $key, $this->limit((string) $value, self::MAX_EMBED_FIELD_LENGTH));
        }

        $message->embed($embed);
    }

    private function limit(string $value, int $length): string
    {
        return mb_strimwidth($value, 0, $length, '...');
    }
}
