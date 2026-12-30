<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The cursor in the first field in error is core-bundle's controller since 1.55 (its behaviour is guarded there): the
 * applications go on importing it from here, and a copy would drift from the only one that is maintained.
 */
#[CoversNothing]
final class FirstErrorSourceTest extends TestCase
{
    public function testTheControllerIsCoreBundlesOwn(): void
    {
        $root = \dirname(__DIR__, 2);
        $source = (string) file_get_contents($root.'/assets/controllers/first-error_controller.js');

        self::assertStringContainsString("export { default } from '@jul6art/core-bundle/controllers/first-error_controller';", $source);
        self::assertStringNotContainsString('extends Controller', $source);
        self::assertFileExists($root.'/vendor/jul6art/core-bundle/assets/controllers/first-error_controller.js');
    }
}
