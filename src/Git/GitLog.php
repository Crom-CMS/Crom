<?php

declare(strict_types=1);

namespace Crom\Git;

/**
 * Persistent Git error / warning log shown in the CP.
 *
 * @phpstan-type LogEntry array{at: string, level: string, message: string, context?: array<string, mixed>}
 */
final class GitLog
{
    public function path(): string
    {
        return (string) config('crom.git.log_path', storage_path('crom/git-log.json'));
    }

    /**
     * @return list<LogEntry>
     */
    public function all(int $limit = 50): array
    {
        $rows = $this->read();

        return array_slice(array_reverse($rows), 0, $limit);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->append('error', $message, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->append('warning', $message, $context);
    }

    /**
     * @param  array<string, mixed>  $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->append('info', $message, $context);
    }

    public function clear(): void
    {
        $path = $this->path();
        if (is_file($path)) {
            @unlink($path);
        }
    }

    /**
     * Latest warning/error suitable for a CP banner (or null).
     *
     * @return LogEntry|null
     */
    public function latestAlert(): ?array
    {
        foreach ($this->all(20) as $row) {
            if (in_array($row['level'] ?? '', ['error', 'warning'], true)) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function append(string $level, string $message, array $context): void
    {
        $rows = $this->read();
        $rows[] = array_filter([
            'at' => now()->toIso8601String(),
            'level' => $level,
            'message' => $message,
            'context' => $context === [] ? null : $context,
        ], fn ($v) => $v !== null);

        // Keep the last 200 entries.
        if (count($rows) > 200) {
            $rows = array_slice($rows, -200);
        }

        $path = $this->path();
        $dir = dirname($path);
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        file_put_contents($path, json_encode($rows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    }

    /**
     * @return list<LogEntry>
     */
    private function read(): array
    {
        $path = $this->path();
        if (! is_file($path)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($path), true);

        return is_array($decoded) ? array_values($decoded) : [];
    }
}
