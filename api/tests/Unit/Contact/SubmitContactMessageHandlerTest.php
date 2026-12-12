<?php

declare(strict_types=1);

namespace App\Tests\Unit\Contact;

use App\Contact\Application\SubmitContactMessage;
use App\Contact\Application\SubmitContactMessageHandler;
use App\Contact\Domain\ContactMessage;
use App\Contact\Domain\ContactMessageNotFound;
use App\Contact\Domain\ContactMessageRepository;
use App\Contact\Domain\ContactMessageStatus;
use App\Contact\Domain\ContactNotificationFailed;
use App\Contact\Domain\ContactNotifier;
use App\Contact\Domain\InvalidContactMessage;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Symfony\Component\Clock\MockClock;

final class SubmitContactMessageHandlerTest extends TestCase
{
    /** @var list<string> ordre des appels : save, notify */
    private array $calls = [];

    /** @var list<ContactMessage> */
    private array $saved = [];

    /** @var list<array{string, string, array<mixed>}> */
    private array $logs = [];

    private bool $notifierFails = false;

    private function handler(): SubmitContactMessageHandler
    {
        $test = $this;
        $repository = new readonly class ($test) implements ContactMessageRepository {
            public function __construct(private SubmitContactMessageHandlerTest $test) {}

            public function save(ContactMessage $message): void
            {
                $this->test->record('save', $message);
            }

            public function get(string $id): ContactMessage
            {
                throw ContactMessageNotFound::withId($id);
            }

            public function delete(ContactMessage $message): void {}

            public function list(): array
            {
                return [];
            }

            public function countUnread(): int
            {
                return 0;
            }

            public function deleteReceivedBefore(\DateTimeImmutable $cutoff): int
            {
                return 0;
            }
        };
        $notifier = new readonly class ($test) implements ContactNotifier {
            public function __construct(private SubmitContactMessageHandlerTest $test) {}

            public function notify(ContactMessage $message): void
            {
                $this->test->record('notify', $message);
            }
        };
        $logger = new class ($test) extends AbstractLogger {
            public function __construct(private readonly SubmitContactMessageHandlerTest $test) {}

            /**
             * @param array<mixed> $context
             */
            public function log(mixed $level, string|\Stringable $message, array $context = []): void
            {
                $this->test->log(\is_string($level) ? $level : 'unknown', (string) $message, $context);
            }
        };

        return new SubmitContactMessageHandler($repository, $notifier, new MockClock('2026-12-10 12:00:00', 'UTC'), $logger);
    }

    /** @internal appelé par les doubles */
    public function record(string $call, ContactMessage $message): void
    {
        $this->calls[] = $call;
        if ('save' === $call) {
            $this->saved[] = $message;
        }
        if ('notify' === $call && $this->notifierFails) {
            throw ContactNotificationFailed::forMessage($message->id(), new \RuntimeException('SMTP 550 claire@example.com'));
        }
    }

    /**
     * @param array<mixed> $context
     *
     * @internal appelé par les doubles
     */
    public function log(string $level, string $message, array $context): void
    {
        $this->logs[] = [$level, $message, $context];
    }

    /**
     * @return array<string, string>
     */
    private function fields(): array
    {
        return ['name' => 'Claire Martin', 'email' => 'claire@example.com', 'subject' => 'Un projet', 'message' => 'Bonjour'];
    }

    public function testStoresUnreadMessageThenNotifies(): void
    {
        $id = $this->handler()(new SubmitContactMessage($this->fields()));

        self::assertSame(['save', 'notify'], $this->calls);
        self::assertCount(1, $this->saved);
        self::assertSame($id, $this->saved[0]->id());
        self::assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $id);
        self::assertSame(ContactMessageStatus::Unread, $this->saved[0]->status());
        self::assertSame('2026-12-10 12:00:00', $this->saved[0]->receivedAt()->format('Y-m-d H:i:s'));
        self::assertSame($this->fields(), $this->saved[0]->content()->toArray());
        self::assertSame([], $this->logs);
    }

    public function testInvalidFieldsStoreAndNotifyNothing(): void
    {
        try {
            $this->handler()(new SubmitContactMessage(['email' => 'invalide']));
            self::fail('InvalidContactMessage attendue.');
        } catch (InvalidContactMessage $e) {
            self::assertCount(4, $e->violations);
        }

        self::assertSame([], $this->calls);
    }

    public function testNotificationFailureKeepsMessageAndLogsOnlyItsId(): void
    {
        $this->notifierFails = true;

        $id = $this->handler()(new SubmitContactMessage($this->fields()));

        self::assertSame(['save', 'notify'], $this->calls);
        self::assertCount(1, $this->logs);
        [$level, $message, $context] = $this->logs[0];
        self::assertSame('error', $level);
        self::assertStringContainsString($id, $message);
        self::assertSame(['messageId' => $id], $context);
        self::assertStringNotContainsString('claire', $message . json_encode($context, \JSON_THROW_ON_ERROR));
    }
}
