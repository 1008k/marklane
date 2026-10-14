<?php

if (!defined('ABSPATH')) {
    exit;
}

final class Marklane_Pro_Core_Compatibility
{
    public const SUPPORTED_API_VERSION = 1;

    public static function has_required_classes(): bool
    {
        return class_exists('Marklane_Importer')
            && class_exists('Marklane_Frontmatter_Validator')
            && class_exists('Marklane_Batch_Importer');
    }

    public static function supports_api_version(?int $api_version): bool
    {
        return $api_version === null || $api_version === self::SUPPORTED_API_VERSION;
    }

    public static function is_compatible(): bool
    {
        if (!self::has_required_classes()) {
            return false;
        }

        $api_version = defined('MARKLANE_EXTENSION_API_VERSION')
            ? (int) constant('MARKLANE_EXTENSION_API_VERSION')
            : null;

        return self::supports_api_version($api_version);
    }
}
