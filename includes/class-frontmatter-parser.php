<?php

if (!defined('ABSPATH')) {
    exit;
}

use Symfony\Component\Yaml\Yaml;

final class HMI_Frontmatter_Parser
{
    /**
     * @return array{frontmatter: array<string, mixed>, markdown: string, normalized_source: string}
     */
    public function parse_file(string $file_path): array
    {
        if (!is_readable($file_path)) {
            throw new RuntimeException('アップロードされたファイルを読み込めません。');
        }

        $contents = file_get_contents($file_path);
        if ($contents === false) {
            throw new RuntimeException('アップロードされたファイルの読み込みに失敗しました。');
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
            throw new RuntimeException('Markdown ファイルは UTF-8 である必要があります。');
        }

        $normalized = str_replace(array("\r\n", "\r"), "\n", $contents);

        if (!preg_match('/\A---\n(.*?)\n---\n?(.*)\z/s', $normalized, $matches)) {
            throw new RuntimeException('frontmatter が見つかりません。ファイル先頭に YAML frontmatter が必要です。');
        }

        if (!class_exists(Yaml::class)) {
            throw new RuntimeException('YAML パーサーが見つかりません。`composer install` を実行してください。');
        }

        try {
            $frontmatter = Yaml::parse($matches[1]);
        } catch (Throwable $throwable) {
            // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Previous exception is attached for debugging and is not rendered directly.
            throw new RuntimeException('YAML の構文が不正です。', 0, $throwable);
        }

        if (!is_array($frontmatter)) {
            throw new RuntimeException('frontmatter は連想配列として解釈できる必要があります。');
        }

        $markdown = ltrim($matches[2], "\n");
        if (trim($markdown) === '') {
            throw new RuntimeException('Markdown 本文が空です。');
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
}
