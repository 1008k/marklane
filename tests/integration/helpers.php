<?php

// Runs through WP-CLI against the installed distribution, not the PHPUnit stubs.
function marklane_integration_expect(bool $condition, string $message, array $result = array()): void
{
    if (!$condition) {
        throw new RuntimeException($message . ' ' . wp_json_encode($result));
    }
}

function marklane_integration_import(string $slug, string $body, array $options, string $frontmatter = ''): array
{
    $path = tempnam(sys_get_temp_dir(), 'marklane-test-');
    if ($path === false) {
        throw new RuntimeException('Could not create Markdown fixture.');
    }

    try {
        file_put_contents($path, "---\ntitle: Integration fixture\nslug: $slug\npostType: post\nstatus: publish\n$frontmatter---\n$body\n");
        return marklane_create_importer()->process(
            array('name' => $slug . '.md', 'tmp_name' => $path, 'error' => UPLOAD_ERR_OK),
            $options
        );
    } finally {
        unlink($path);
    }
}

