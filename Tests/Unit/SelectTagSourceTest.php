<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Every `<select>` this bundle writes in a template mounts the Select2 controller.
 *
 * The consumers' rule is that no native `<select>` reaches the screen: a browser control, drawn by the OS, sits
 * next to themed Select2 boxes and reads as a different product. The performance screen broke it with its
 * « rows per page » box, between two Select2 filters (audit of 2026-12-06). Read from the templates themselves, so
 * a new screen cannot forget it either.
 */
#[CoversNothing]
final class SelectTagSourceTest extends TestCase
{
    public function testEverySelectTagMountsSelect2(): void
    {
        $offenders = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(\dirname(__DIR__, 2).'/Resources/views'));

        foreach ($files as $file) {
            if (!$file instanceof \SplFileInfo || !str_ends_with($file->getFilename(), '.html.twig')) {
                continue;
            }

            // Twig comments out first: a docblock that mentions `<select>` is not a tag.
            $source = (string) preg_replace('/\{#.*?#\}/s', '', (string) file_get_contents($file->getPathname()));
            // The opening tag only, up to its first `>`.
            preg_match_all('/<select\b[^>]*>/', $source, $tags);
            foreach ($tags[0] as $tag) {
                if (!str_contains($tag, 'data-controller="ui--select2"')) {
                    $offenders[] = $file->getFilename().': '.preg_replace('/\s+/', ' ', $tag);
                }
            }
        }

        self::assertSame([], $offenders, 'A native <select> in a bundle template.');
    }
}
