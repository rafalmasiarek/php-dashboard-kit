<?php

declare(strict_types=1);

namespace rafalmasiarek\DashboardKit\Tests\Http\Fixtures;

use Psr\Log\AbstractLogger;
use Stringable;

/**
 * PSR-3 logger that keeps every record in memory for assertions.
 *
 * @package rafalmasiarek\DashboardKit\Tests\Http\Fixtures
 *
 * @since 7.0.0
 */
final class RecordingLogger extends AbstractLogger
{
    /**
     * Logged records, in call order.
     *
     * @var list<array{level: string, message: string, context: array<string, mixed>}>
     */
    public array $records = [];

    /**
     * Records one log entry.
     *
     * @since 7.0.0
     *
     * @param mixed                $level   PSR-3 log level.
     * @param string|Stringable    $message Log message.
     * @param array<string, mixed> $context Log context.
     *
     * @return void
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
    }
}
