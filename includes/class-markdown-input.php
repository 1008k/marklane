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
