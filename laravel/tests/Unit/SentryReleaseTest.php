<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Sentry\ClientBuilder;
use Sentry\Event;
use Sentry\Transport\Result;
use Sentry\Transport\ResultStatus;
use Sentry\Transport\TransportInterface;
use Tests\TestCase;

/** The production image sets SENTRY_RELEASE to the full source commit (Dockerfile). */
class SentryReleaseTest extends TestCase
{
    #[DataProvider('releases')]
    public function test_a_sent_event_carries_the_source_commit(string $environment, ?string $release): void
    {
        $_ENV['SENTRY_RELEASE'] = $_SERVER['SENTRY_RELEASE'] = $environment;
        try {
            config(['sentry' => ['dsn' => 'https://public@example.com/1'] + require config_path('sentry.php')]);
        } finally {
            unset($_ENV['SENTRY_RELEASE'], $_SERVER['SENTRY_RELEASE']);
        }

        $transport = new class implements TransportInterface
        {
            public ?Event $event = null;

            public function send(Event $event): Result
            {
                $this->event = $event;

                return new Result(ResultStatus::success(), $event);
            }

            public function close(?int $timeout = null): Result
            {
                return new Result(ResultStatus::success());
            }
        };

        // The client that sentry-laravel builds from the configuration; only the network is replaced.
        app(ClientBuilder::class)->setTransport($transport)->getClient()->captureException(new RuntimeException('x'));

        $this->assertNotNull($transport->event);
        $this->assertSame($release, $transport->event->getRelease());
    }

    /** @return array<string, array{string, ?string}> */
    public static function releases(): array
    {
        return [
            'the image has a source commit' => ['163d6edb41703c000ed585fc8aefd016f87321c8', '163d6edb41703c000ed585fc8aefd016f87321c8'],
            'the image was built without one' => ['', null],
        ];
    }
}
