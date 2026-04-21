<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Frontmatter_Exception extends RuntimeException
{
    /**
     * @var array<int, string>
     */
    private array $fields;

    /**
     * @param array<int, string> $fields
     */
    public function __construct(string $message, array $fields, int $code = 0, ?Throwable $previous = null)
    {
        parent::__construct($message, $code, $previous);
        $this->fields = array_values(array_unique(array_filter($fields, 'is_string')));
    }

    /**
     * @return array<int, string>
     */
    public function get_fields(): array
    {
        return $this->fields;
    }
}
