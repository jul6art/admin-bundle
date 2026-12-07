<?php

declare(strict_types=1);

namespace Jul6Art\AdminBundle\Tests\Unit;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Every page the bundle ships names the product in its tab, like the pages of the shell around it (cegeta, audit of
 * 2026-12-06: the performance screen read « Performance » alone, every other tab « … · Cegeta »).
 */
#[CoversNothing]
final class PageTitleSourceTest extends TestCase
{
    public function testEveryTitleBlockEndsWithTheProductsName(): void
    {
        $views = \dirname(__DIR__, 2).'/Resources/views';
        $bare = [];

        /** @var \SplFileInfo $file */
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($views, \RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            $path = $file->getPathname();
            if (!str_ends_with($path, '.twig')) {
                continue;
            }

            $source = (string) file_get_contents($path);
            if (1 === preg_match('/\{%\s*block title\s*%\}(.*?)\{%\s*endblock\s*%\}/s', $source, $title) && !str_contains($title[1], 'admin_branding().name')) {
                $bare[] = substr($path, \strlen($views) + 1);
            }
        }

        self::assertSame([], $bare, 'Ces pages titrent leur onglet sans le nom du produit : « … · {{ admin_branding().name }} ».');
    }
}
