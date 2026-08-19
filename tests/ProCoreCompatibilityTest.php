<?php

require_once dirname(__DIR__) . '/pro/includes/class-pro-core-compatibility.php';

use PHPUnit\Framework\TestCase;

final class ProCoreCompatibilityTest extends TestCase
{
    public function test_legacy_core_without_api_version_remains_compatible(): void
    {
        self::assertTrue(Marklane_Pro_Core_Compatibility::supports_api_version(null));
    }

    public function test_matching_core_api_version_is_supported(): void
    {
        self::assertTrue(Marklane_Pro_Core_Compatibility::supports_api_version(1));
    }

    public function test_future_incompatible_core_api_version_is_rejected(): void
    {
        self::assertFalse(Marklane_Pro_Core_Compatibility::supports_api_version(2));
    }

    public function test_required_core_classes_are_available_in_shared_test_runtime(): void
    {
        self::assertTrue(Marklane_Pro_Core_Compatibility::has_required_classes());
    }
}
