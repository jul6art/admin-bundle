<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A toast is ANNOUNCED to a screen reader: its text was in a `<span>` of a `<div>`, with neither role nor live region
 * (devinthedocs, 2026-12-15). Two live regions, empty when the page loads, receive the text of each toast once the
 * controller is connected — a region that already holds its text at load announces nothing. An error is an alert.
 *
 * A source guard: this bundle ships no JavaScript runner.
 */
#[CoversNothing]
final class ToastAnnouncementSourceTest extends TestCase
{
    public function testEveryToastIsWrittenIntoItsLiveRegion(): void
    {
        $source = (string) file_get_contents(\dirname(__DIR__, 2).'/assets/controllers/toast_controller.js');

        self::assertStringContainsString("static targets = ['item', 'polite', 'assertive'];", $source);
        self::assertStringContainsString("'error' === type ? this.assertiveTarget : this.politeTarget", $source, 'Une erreur est une alerte.');
        self::assertMatchesRegularExpression('/connect\(\) \{[^}]*this\.itemTargets\.forEach\(\(item\) => \{[^}]*this\._announce\(/s', $source, 'Les toasts du serveur, annoncés après la connexion.');
        self::assertMatchesRegularExpression('/_addToast\(message, type\) \{.*?this\._announce\(text\.textContent, type\);/s', $source, 'Les toasts du JavaScript aussi.');
        self::assertStringContainsString('region.textContent = ', $source);
        self::assertDoesNotMatchRegularExpression('/\.innerHTML\s*=/', $source, 'Un message peut porter une valeur tapée.');
    }
}
