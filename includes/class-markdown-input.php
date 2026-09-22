<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Markdown_Input
{
    /**
     * @var array<string, mixed>
     */
    private array $file;

    /**
     * @param array<string, mixed> $file
     */
    private function __construct(array $file)
    {
        $this->file = $file;
    }

    /**
     * Wrap an existing WordPress/PHP uploaded-file style payload.
     *
     * Validation remains the importer's responsibility so this compatibility
     * adapter does not introduce a second validation path.
     *
     * @param array<string, mixed> $file
     */
    public static function from_uploaded_file(array $file): self
    {
        return new self($file);
    }

    /**
     * Materialize a Markdown source that already exists as a local file.
     *
     * External adapters such as REST or GitHub can download content to a
     * temporary path, then create the same input type used by admin uploads.
     *
     * @param array<string, mixed> $metadata
     */
    public static function from_local_file(string $name, string $path, array $metadata = array()): self
    {
        $file = $metadata;
        $file['name'] = $name;
        $file['tmp_name'] = $path;
        $file['error'] = UPLOAD_ERR_OK;
        $file['is_cached'] = true;

        return new self($file);
    }

    public function get_name(): string
    {
        return isset($this->file['name']) ? (string) $this->file['name'] : '';
    }

    public function get_local_path(): string
    {
        return isset($this->file['tmp_name']) ? (string) $this->file['tmp_name'] : '';
    }

    /**
     * Compatibility bridge for the current importer contract.
     *
     * @return array<string, mixed>
     */
    public function to_uploaded_file(): array
    {
        return $this->file;
    }
}
