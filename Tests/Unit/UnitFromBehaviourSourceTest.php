<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The controller ui-bundle's `CustomCountType` relies on when given `unit_from` (ui-bundle 2.8): the
 * add-on of a count shows the unit chosen in another field of the same form.
 *
 * Same reasoning as {@see DecimalBehaviourSourceTest}: no JavaScript runner in this bundle, so what
 * these cases pin is that the decisions are still MADE in the file, against the markup ui-bundle
 * writes (`data-form--unit-from-source-value`, targets `addon` and `unit`).
 */
#[CoversNothing]
final class UnitFromBehaviourSourceTest extends TestCase
{
    /** The names ui-bundle's theme writes: a renamed target or value leaves every add-on frozen, silently. */
    public function testItReadsTheMarkupUiBundleWrites(): void
    {
        $source = self::read();

        self::assertStringContainsString("static targets = ['addon', 'unit'];", $source);
        self::assertStringContainsString('static values = { source: String };', $source);
    }

    /**
     * The placeholder of a select says nothing about a unit: an empty value is no unit, and the add-on
     * hides. Through `style`, never a `hidden` class the consumer's Tailwind may not generate.
     */
    public function testThePlaceholderIsNoUnitAndHidesTheAddOn(): void
    {
        $source = self::read();

        self::assertStringContainsString("'' !== option.value ? option.textContent.trim() : ''", $source);
        self::assertStringContainsString("this.addonTarget.style.display = '' === unit ? 'none' : ''", $source);
        self::assertStringNotContainsString("classList.toggle('hidden'", $source);
    }

    /** Select2 dispatches a native `change` on the select: that is the event followed, and released. */
    public function testItFollowsEachChangeAndLetsGo(): void
    {
        $source = self::read();

        self::assertStringContainsString("source.addEventListener('change', this.sync)", $source);
        self::assertStringContainsString("source.removeEventListener('change', this.sync)", $source);
    }

    private static function read(): string
    {
        $path = \dirname(__DIR__, 2).'/assets/controllers/unit-from_controller.js';

        self::assertFileExists($path);

        return (string) file_get_contents($path);
    }
}
