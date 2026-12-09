<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Logger
{
    /**
     * @var array<int, array{level: string, message: string, translation_language?: string, translation_languages?: array<int, string>}>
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

    public function missing_translation(string $language, string $slug): void
    {
        $this->entries[] = array(
            'level' => 'warning',
            'message' => sprintf(
                /* translators: 1: Polylang language slug, 2: post slug. */
                __('Translation target for language `%1$s` with slug `%2$s` was not found.', 'marklane'),
                sanitize_key($language),
                sanitize_title($slug)
            ),
            'translation_language' => $language,
        );
    }

    /**
     * @param array<int, string> $languages
     * @return array{level: string, message: string, translation_languages: array<int, string>}
     */
    public static function translation_targets_entry(array $languages): array
    {
        return array(
            'level' => 'info',
            'message' => __('Translation targets', 'marklane') . ': ' . implode(', ', $languages),
            'translation_languages' => $languages,
        );
    }

    /**
     * @param array<int, string> $languages
     */
    public function translation_targets(array $languages): void
    {
        $this->entries[] = self::translation_targets_entry($languages);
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
     * @return array<int, array{level: string, message: string, translation_language?: string, translation_languages?: array<int, string>}>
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
