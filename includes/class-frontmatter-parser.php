<?php

if (!defined('ABSPATH')) {
    exit;
}

use Symfony\Component\Yaml\Yaml;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception messages for server-side handling, not direct output.
final class MUI_Frontmatter_Parser
{
    /**
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string}
     */
    public function parse_file(string $file_path): array
    {
        if (!is_readable($file_path)) {
            throw new RuntimeException(__('Could not read the uploaded file.', 'markdown-upload-importer'));
        }

        $contents = file_get_contents($file_path);
        if ($contents === false) {
            throw new RuntimeException(__('Failed to read the uploaded file.', 'markdown-upload-importer'));
        }

        return $this->parse_string($contents);
    }

    /**
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string}
     */
    public function parse_string(string $contents): array
    {
        $contents = $this->strip_utf8_bom($contents);

        if (!$this->is_utf8($contents)) {
            throw new RuntimeException(__('Markdown files must be UTF-8 encoded.', 'markdown-upload-importer'));
        }

        $normalized = str_replace(array("\r\n", "\r"), "\n", $contents);

        if (!preg_match('/\A---\n(.*?)\n---\n?(.*)\z/s', $normalized, $matches)) {
            throw new RuntimeException(__('Frontmatter not found. YAML frontmatter is required at the top of the file.', 'markdown-upload-importer'));
        }

        if (!class_exists(Yaml::class)) {
            throw new RuntimeException(__('YAML parser not found. Run `composer install`.', 'markdown-upload-importer'));
        }

        $normalized_frontmatter = $this->normalize_plain_date_scalar($matches[1]);

        try {
            $frontmatter = Yaml::parse($normalized_frontmatter);
        } catch (Throwable $throwable) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The previous throwable is chained for internal error handling.
            throw new RuntimeException(__('Invalid YAML syntax.', 'markdown-upload-importer'), 0, $throwable);
        }

        if (!is_array($frontmatter)) {
            throw new RuntimeException(__('Frontmatter must parse to an associative array.', 'markdown-upload-importer'));
        }

        $markdown = ltrim($matches[2], "\n");
        if (trim($markdown) === '') {
            throw new RuntimeException(__('Markdown content is empty.', 'markdown-upload-importer'));
        }

        return array(
            'frontmatter' => $frontmatter,
            'markdown' => $markdown,
            'normalized_source' => $normalized,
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
        if (str_starts_with($contents, "\xEF\xBB\xBF")) {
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
