<?php

if (!defined('ABSPATH')) {
    exit;
}

use League\CommonMark\GithubFlavoredMarkdownConverter;

final class MUI_Markdown_Converter
{
    /**
     * @return array{html: string, warnings: array<int, string>}
     */
    public function convert(string $markdown): array
    {
        if (!class_exists(GithubFlavoredMarkdownConverter::class)) {
            throw new RuntimeException('Markdown コンバーターが見つかりません。`composer install` を実行してください。');
        }

        $converter = new GithubFlavoredMarkdownConverter(
            array(
                'html_input' => 'allow',
                'allow_unsafe_links' => false,
            )
        );

        $warnings = $this->detect_local_asset_references($markdown);
        $html = (string) $converter->convert($markdown);

        return array(
            'html' => wp_kses_post($html),
            'warnings' => $warnings,
        );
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

            $warnings[] = '相対パス画像またはローカル参照を検出しました。MVP では自動変換しません。';
            break;
        }

        return $warnings;
    }
}
