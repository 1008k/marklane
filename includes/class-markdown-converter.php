<?php

if (!defined('ABSPATH')) {
    exit;
}

use League\CommonMark\GithubFlavoredMarkdownConverter;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- This file builds exception and warning strings for server-side handling, not direct output.
final class Marklane_Markdown_Converter
{
    private const STRONG_BOUNDARY_COMMENT = '<!--marklane-strong-boundary-->';

    /**
     * @return array{html: string, warnings: array<int, string>}
     */
    public function convert(string $markdown): array
    {
        if (!class_exists(GithubFlavoredMarkdownConverter::class)) {
            throw new RuntimeException(__('Markdown converter not found. Run `composer install`.', 'marklane'));
        }

        $converter = new GithubFlavoredMarkdownConverter(
            array(
                'html_input' => 'allow',
                'allow_unsafe_links' => false,
            )
        );

        $warnings = $this->detect_local_asset_references($markdown);
        $html = (string) $converter->convert($this->normalize_cjk_strong_boundaries($markdown));
        $html = str_replace(self::STRONG_BOUNDARY_COMMENT, '', $html);

        return array(
            'html' => wp_kses_post($html),
            'warnings' => $warnings,
        );
    }

    private function normalize_cjk_strong_boundaries(string $markdown): string
    {
        $enabled = (bool) apply_filters('marklane_enable_markdown_compatibility_preprocessing', false, $markdown);
        if (!$enabled) {
            return $markdown;
        }

        $lines = preg_split('/(\n)/', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($lines)) {
            return $markdown;
        }

        $normalized = '';
        $fence_marker = '';
        $at_line_start = true;

        foreach ($lines as $part) {
            if ($part === "\n") {
                $normalized .= $part;
                $at_line_start = true;
                continue;
            }

            if ($at_line_start && preg_match('/^\s*(`{3,}|~{3,})/', $part, $matches) === 1) {
                $marker = (string) $matches[1];
                if ($fence_marker === '') {
                    $fence_marker = $marker[0];
                } elseif ($marker[0] === $fence_marker) {
                    $fence_marker = '';
                }
            }

            $normalized .= $fence_marker === ''
                ? $this->normalize_inline_cjk_strong_boundaries($part)
                : $part;
            $at_line_start = false;
        }

        return $normalized;
    }

    private function normalize_inline_cjk_strong_boundaries(string $markdown): string
    {
        $parts = preg_split('/(`+[^`\n]*`+)/u', $markdown, -1, PREG_SPLIT_DELIM_CAPTURE);
        if (!is_array($parts)) {
            return $markdown;
        }

        $pattern = (string) apply_filters(
            'marklane_markdown_compatibility_strong_boundary_pattern',
            '/(?<!\*)\*\*((?=\S)(?:(?!\*\*)[^\n])*?[」』）\]】〉》。、，！？!?.,:;"\'’”])\*\*(?=[\p{L}\p{N}])/u',
            $markdown
        );
        if ($pattern === '') {
            return $markdown;
        }

        foreach ($parts as $index => $part) {
            if ($part === '' || $part[0] === '`') {
                continue;
            }

            $replaced = @preg_replace(
                $pattern,
                self::STRONG_BOUNDARY_COMMENT . '**$1**' . self::STRONG_BOUNDARY_COMMENT,
                $part
            );
            if (is_string($replaced)) {
                $parts[$index] = $replaced;
            }
        }

        return implode('', $parts);
    }

    /**
     * @return array<int, string>
     */
    private function detect_local_asset_references(string $markdown): array
    {
        $warnings = array();

        if (!preg_match_all('/!\[[^\]]*]\(([^)\s]+)(?:\s+"[^"]*")?\)/', $markdown, $matches)) {
            return $warnings;
        }

        foreach ($matches[1] as $destination) {
            if (preg_match('#^https?://#i', $destination) === 1 || str_starts_with($destination, 'data:')) {
                continue;
            }

            $warnings[] = __('Some relative image paths could not be resolved automatically.', 'marklane');
            break;
        }

        return $warnings;
    }
}
// phpcs:enable WordPress.Security.EscapeOutput.ExceptionNotEscaped
