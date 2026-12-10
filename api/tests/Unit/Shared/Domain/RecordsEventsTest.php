<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Domain;

use App\Shared\Domain\DomainEvent;
use App\Shared\Domain\RecordsEvents;
use PHPUnit\Framework\TestCase;

final class RecordsEventsTest extends TestCase
{
    public function testPullEventsReturnsRecordedEventsInOrderThenEmpties(): void
    {
        $first = $this->event();
        $second = $this->event();
        $subject = new class {
            use RecordsEvents;

            public function emit(DomainEvent $event): void
            {
                $this->record($event);
            }
        };

        $subject->emit($first);
        $subject->emit($second);

        self::assertSame([$first, $second], $subject->pullEvents());
        self::assertSame([], $subject->pullEvents());
    }

    private function event(): DomainEvent
    {
        return new class implements DomainEvent {
            public function occurredAt(): \DateTimeImmutable
            {
                return new \DateTimeImmutable('2026-12-10');
            }
        };
    }
}
