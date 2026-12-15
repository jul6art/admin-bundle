<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * After a refused submission the cursor waits in the first field in error (1.53): a keyboard or a screen-reader user
 * landed on <body> and had to find what to correct (devinthedocs, 2026-12-15, `form-checklist.md`). Mounted on every
 * form by the application's form theme, it does nothing on a form without error.
 *
 * A source guard: this bundle ships no JavaScript runner.
 */
#[CoversNothing]
final class FirstErrorSourceTest extends TestCase
{
    public function testTheFirstFieldInErrorReceivesTheFocus(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/controllers/first-error_controller.js');

        self::assertStringContainsString("this.element.querySelector('[aria-invalid=\"true\"]')", $source);
        self::assertStringContainsString('queueMicrotask(', $source, 'Après le montage d\'un Select2, comme autofocus.');
        self::assertStringContainsString("'.select2-selection'", $source, 'Un Select2 reçoit le focus par sa sélection, le <select> est caché.');
    }
}
