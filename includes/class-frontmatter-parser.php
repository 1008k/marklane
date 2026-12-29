<?php

if (!defined('ABSPATH')) {
    exit;
}

use Symfony\Component\Yaml\Yaml;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception messages for server-side handling, not direct output.
final class Marklane_Frontmatter_Parser
{
    /**
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool}
     */
    public function parse_file(string $file_path, bool $allow_invalid_frontmatter_fallback = false): array
    {
        if (!is_readable($file_path)) {
            throw new RuntimeException(__('Could not read the uploaded file.', 'marklane'));
        }

        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Reads the local Markdown input selected for import.
        $contents = file_get_contents($file_path);
        if ($contents === false) {
            throw new RuntimeException(__('Failed to read the uploaded file.', 'marklane'));
        }

        return $this->parse_string($contents, $allow_invalid_frontmatter_fallback);
    }

    /**
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string, frontmatter_recovery: bool}
     */
    public function parse_string(string $contents, bool $allow_invalid_frontmatter_fallback = false): array
    {
        $contents = $this->strip_utf8_bom($contents);

        if (!$this->is_utf8($contents)) {
            throw new RuntimeException(__('Markdown files must be UTF-8 encoded.', 'marklane'));
        }

        $normalized = str_replace(array("\r\n", "\r"), "\n", $contents);

        $frontmatter = array();
        $markdown = $normalized;
        $frontmatter_recovery = false;

        if (preg_match('/\A---\n---(?:\n|\z)(.*)\z/s', $normalized, $matches)) {
            $frontmatter = array();
            $markdown = ltrim($matches[1], "\n");
        } elseif (preg_match('/\A---\n(.*?)\n---(?:\n|\z)(.*)\z/s', $normalized, $matches)) {
            $raw_frontmatter = $matches[1];
            $body = $matches[2];

            if (trim($raw_frontmatter) === '') {
                $frontmatter = array();
                $markdown = ltrim($body, "\n");
            } else {
                if (!class_exists(Yaml::class)) {
                    throw new RuntimeException(__('YAML parser not found. Run `composer install`.', 'marklane'));
                }

                $normalized_frontmatter = $this->normalize_plain_date_scalar($raw_frontmatter);

                try {
                    $frontmatter = Yaml::parse($normalized_frontmatter);
                } catch (Throwable $throwable) {
                    if ($allow_invalid_frontmatter_fallback) {
                        $frontmatter = array();
                        $markdown = ltrim($body, "\n");
                        $frontmatter_recovery = true;
                    } else {
                        // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The previous throwable is chained for internal error handling.
                        throw new RuntimeException(__('Invalid YAML syntax.', 'marklane'), 0, $throwable);
                    }
                }

                if (!$frontmatter_recovery && !is_array($frontmatter)) {
                    if ($allow_invalid_frontmatter_fallback) {
                        $frontmatter = array();
                        $markdown = ltrim($body, "\n");
                        $frontmatter_recovery = true;
                    } else {
                        throw new RuntimeException(__('Frontmatter must parse to an associative array.', 'marklane'));
                    }
                }

                if (!$frontmatter_recovery) {
                    $markdown = ltrim($body, "\n");
                }
            }
        }

        if (trim($markdown) === '') {
            throw new RuntimeException(__('Markdown content is empty.', 'marklane'));
        }

        return array(
            'frontmatter' => $frontmatter,
            'markdown' => $markdown,
            'normalized_source' => $normalized,
            'frontmatter_recovery' => $frontmatter_recovery,
        );
    }

    private function is_utf8(string $contents): bool
    {
        if (function_exists('mb_check_encoding')) {
            return mb_check_encoding($contents, 'UTF-8');
        }

        return preg_match('//u', $contents) === 1;
    }

    private function strip_utf8_bom(string $contents): string
    {
        if (strncmp($contents, "\xEF\xBB\xBF", 3) === 0) {
            return substr($contents, 3);
        }

        return $contents;
    }

    private function normalize_plain_date_scalar(string $frontmatter): string
    {
        return (string) preg_replace_callback(
            '/^date:\s*(.+)$/m',
            static function (array $matches): string {
                $value_with_comment = rtrim($matches[1]);
                if ($value_with_comment === '') {
                    return $matches[0];
                }

                $value = $value_with_comment;
                $comment = '';

                if (preg_match('/^(.*?)(\s+#.*)$/', $value_with_comment, $parts) === 1) {
                    $value = rtrim($parts[1]);
                    $comment = $parts[2];
                }

                $trimmed = trim($value);
                if ($trimmed === '' || in_array($trimmed[0], array('"', '\''), true)) {
                    return $matches[0];
                }

                return sprintf(
                    "date: '%s'%s",
                    str_replace("'", "''", $trimmed),
                    $comment
                );
            },
            $frontmatter
        );
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
