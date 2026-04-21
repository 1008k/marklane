<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Logger
{
    /**
     * @var array<int, array{level: string, message: string}>
     */
    private array $entries = array();

    public function reset(): void
    {
        $this->entries = array();
    }

    public function error(string $message): void
    {
        $this->add('error', $message);
    }

    public function warning(string $message): void
    {
        $this->add('warning', $message);
    }

    public function info(string $message): void
    {
        $this->add('info', $message);
    }

    public function success(string $message): void
    {
        $this->add('success', $message);
    }

    /**
     * @return array<int, array{level: string, message: string}>
     */
    public function all(): array
    {
        return $this->entries;
    }

    public function has_errors(): bool
    {
        foreach ($this->entries as $entry) {
            if ($entry['level'] === 'error') {
                return true;
            }
        }

        return false;
    }

    private function add(string $level, string $message): void
    {
        $this->entries[] = array(
            'level' => $level,
            'message' => $message,
        );
    }
}
