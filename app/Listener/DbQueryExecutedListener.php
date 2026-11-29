<?php

declare(strict_types=1);
/**
 * This file is part of MineAdmin.
 *
 * @link     https://www.mineadmin.com
 * @document https://doc.mineadmin.com
 * @contact  root@imoi.cn
 * @license  https://github.com/mineadmin/MineAdmin/blob/master/LICENSE
 */

namespace App\Listener;

use Hyperf\Collection\Arr;
use Hyperf\Contract\ConfigInterface;
use Hyperf\Contract\StdoutLoggerInterface;
use Hyperf\Database\Events\QueryExecuted;
use Hyperf\Event\Contract\ListenerInterface;
use Hyperf\Logger\LoggerFactory;
use Psr\Log\LoggerInterface;

final class DbQueryExecutedListener implements ListenerInterface
{
    private readonly LoggerInterface $logger;

    private readonly LoggerInterface $slowLogger;

    private readonly float $slowThresholdMs;

    public function __construct(
        LoggerFactory $loggerFactory,
        private readonly StdoutLoggerInterface $stdoutLogger,
        private readonly ConfigInterface $config
    ) {
        $this->logger = $loggerFactory->get('sql', 'sql');
        $this->slowLogger = $loggerFactory->get('sql_slow', 'sql_slow');
        $this->slowThresholdMs = (float) $this->config->get('logger.sql_slow.threshold_ms', 300);
    }

    public function listen(): array
    {
        return [QueryExecuted::class];
    }

    public function process(object $event): void
    {
        if (! $event instanceof QueryExecuted) {
            return;
        }

        $sql = $event->sql;
        if (! Arr::isAssoc($event->bindings)) {
            $position = 0;
            foreach ($event->bindings as $value) {
                $position = mb_strpos($sql, '?', $position);
                if ($position === false) {
                    break;
                }
                $value = "'{$value}'";
                $before = mb_substr($sql, 0, $position);
                $after = mb_substr($sql, $position + 1, mb_strlen($sql) - $position);
                $sql = $before . $value . $after;
                $position += mb_strlen($value);
            }
        }

        $message = \sprintf('[%s:%s] %s', $event->connectionName, $event->time, $sql);
        $this->logger->info($message);
        if ($this->slowThresholdMs > 0 && $event->time !== null && $event->time >= $this->slowThresholdMs) {
            try {
                $this->slowLogger->warning($message, [
                    'duration_ms' => $event->time,
                    'threshold_ms' => $this->slowThresholdMs,
                ]);
            } catch (\Throwable $exception) {
                try {
                    @fwrite(
                        \STDERR,
                        \sprintf('[sql_slow] Failed to write slow query log (%s).%s', $exception::class, \PHP_EOL)
                    );
                } catch (\Throwable) {
                    // stderr 不可用时也不能影响已完成的查询。
                }
            }
        }
        if ($this->config->get('debug', false)) {
            $this->stdoutLogger->info($message);
        }
    }
}
