<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Http;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use rafalmasiarek\DashboardKit\Http\SafeErrorHandler;
use rafalmasiarek\DashboardKit\Tests\Http\Fixtures\RecordingLogger;
use Slim\Exception\HttpNotFoundException;
use Slim\Psr7\Factory\ResponseFactory;
use Slim\Psr7\Factory\ServerRequestFactory;

/**
 * Asserts how SafeErrorHandler logs the errors it handles.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Http
 *
 * @since 7.0.0
 */
#[CoversClass(SafeErrorHandler::class)]
final class SafeErrorHandlerTest extends TestCase
{
    /**
     * Runs the handler for one exception and returns the single logged record.
     *
     * @param \Throwable $exception       Exception to handle.
     * @param bool       $logErrorDetails Whether the exception is attached to the log context.
     *
     * @return array{level: string, message: string, context: array<string, mixed>}
     */
    private function handle(\Throwable $exception, bool $logErrorDetails = true): array
    {
        $logger  = new RecordingLogger();
        $request = (new ServerRequestFactory())->createServerRequest('GET', '/v1/things')->withHeader('Accept', 'application/json');

        (new SafeErrorHandler(new ResponseFactory(), $logger))($request, $exception, false, true, $logErrorDetails);

        self::assertCount(1, $logger->records);

        return $logger->records[0];
    }

    /**
     * Asserts an unhandled server error is logged at error level with its origin, status and exception.
     *
     * @since 7.0.0
     *
     * @return void
     */
    public function testServerErrorIsLoggedAsUncaughtWithException(): void
    {
        $exception = new RuntimeException('database unavailable');

        $record = $this->handle($exception);

        self::assertSame('error', $record['level']);
        self::assertSame(SafeErrorHandler::LOG_ORIGIN_UNCAUGHT, $record['context'][SafeErrorHandler::LOG_ORIGIN_KEY]);
        self::assertSame(500, $record['context']['http.status']);
        self::assertSame($exception, $record['context']['exception']);
    }

    /**
     * Asserts a client error keeps its origin and status but is logged as a warning.
     *
     * @since 7.0.0
     *
     * @return void
     */
    public function testClientErrorIsLoggedAsWarningWithOrigin(): void
    {
        $request   = (new ServerRequestFactory())->createServerRequest('GET', '/missing');
        $exception = new HttpNotFoundException($request);

        $record = $this->handle($exception);

        self::assertSame('warning', $record['level']);
        self::assertSame(SafeErrorHandler::LOG_ORIGIN_UNCAUGHT, $record['context'][SafeErrorHandler::LOG_ORIGIN_KEY]);
        self::assertSame(404, $record['context']['http.status']);
    }

    /**
     * Asserts the origin is logged even when exception details are not.
     *
     * @since 7.0.0
     *
     * @return void
     */
    public function testOriginIsLoggedWithoutExceptionDetails(): void
    {
        $record = $this->handle(new RuntimeException('boom'), false);

        self::assertSame(SafeErrorHandler::LOG_ORIGIN_UNCAUGHT, $record['context'][SafeErrorHandler::LOG_ORIGIN_KEY]);
        self::assertArrayNotHasKey('exception', $record['context']);
    }
}
