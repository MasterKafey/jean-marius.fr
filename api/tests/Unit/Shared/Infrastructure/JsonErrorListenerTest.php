<?php

declare(strict_types=1);

namespace App\Tests\Unit\Shared\Infrastructure;

use App\Shared\Domain\Forbidden;
use App\Shared\Infrastructure\Http\JsonErrorListener;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\Kernel;

final class JsonErrorListenerTest extends TestCase
{
    public function testForbiddenBecomesJson403(): void
    {
        $event = $this->handle('/api/admin/x', Forbidden::ownerOnly());

        self::assertSame(403, $event->getResponse()?->getStatusCode());
        self::assertSame('{"error":"forbidden"}', $event->getResponse()->getContent());
    }

    public function testForbiddenOutsideApiIsLeftAlone(): void
    {
        self::assertNull($this->handle('/admin', Forbidden::ownerOnly())->getResponse());
    }

    public function testUnexpectedErrorsAreNeverHiddenBehindJson(): void
    {
        self::assertNull($this->handle('/api/health', new \RuntimeException('boom'))->getResponse());
    }

    private function handle(string $path, \Throwable $throwable): ExceptionEvent
    {
        $kernel = self::createStub(Kernel::class);
        $event = new ExceptionEvent($kernel, Request::create($path), HttpKernelInterface::MAIN_REQUEST, $throwable);

        new JsonErrorListener()($event);

        return $event;
    }
}
