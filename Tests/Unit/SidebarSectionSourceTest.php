<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * ⚠️ **The group of the current page is open** (1.50), whatever was stored: a group folded once stayed folded on every
 * visit — the page shown, its entry in the menu hidden. The stored state only decides for the OTHER groups.
 *
 * A source guard: this bundle ships no JavaScript runner.
 */
#[CoversNothing]
final class SidebarSectionSourceTest extends TestCase
{
    public function testTheActiveGroupWinsOverTheStoredState(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/controllers/sidebar-section_controller.js');

        self::assertStringContainsString('this._open = this.activeValue || (null !== stored ? stored : false);', $source, 'Le groupe de la page active reste replié s\'il l\'a été une fois.');
        self::assertStringNotContainsString('this._open = (null !== stored) ? stored : this.activeValue;', $source);
    }

    /** Opening or folding a section is said, not only drawn (1.53): its button carries `aria-expanded`. */
    public function testTheButtonSaysWhetherTheSectionIsOpen(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/controllers/sidebar-section_controller.js');

        self::assertStringContainsString("button.setAttribute('aria-expanded', this._open ? 'true' : 'false');", $source);
    }
}
