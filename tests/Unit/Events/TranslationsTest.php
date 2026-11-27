<?php

namespace Connectato\PrestaShop\Tests\Unit\Events;

use Connectato\PrestaShop\Events\Admin\EventsPanel;
use PHPUnit\Framework\TestCase;

/**
 * Every string of the area, in its templates and its code, has its Romanian
 * in the area's catalogue, and the catalogue holds nothing else.
 */
final class TranslationsTest extends TestCase
{
    public const CATALOGUE = 'translations/ro-RO/ModulesConnectatoEvents.ro-RO.xlf';

    public function testEveryStringHasItsRomanianAndNoMore(): void
    {
        $catalogue = $this->catalogue();

        self::assertSame($this->used(), array_keys($catalogue));
        foreach ($catalogue as $source => $target) {
            self::assertNotSame('', trim($target), $source);
            self::assertSame(0, preg_match('/[\x{2013}\x{2014}\x{201E}\x{201C}\x{201D}]/u', $target), $source . ': no en or em dash, straight quotes only');
        }
    }

    /**
     * @return list<string> sorted
     */
    private function used()
    {
        $root = dirname(__DIR__, 3);
        $strings = [];

        $template = (string) file_get_contents($root . '/' . EventsPanel::TEMPLATE);
        preg_match_all("/\\{l s='((?:[^'\\\\]|\\\\.)*)'[^}]*d='" . preg_quote(EventsPanel::DOMAIN, '/') . "'/", $template, $matches);
        $strings = array_merge($strings, $matches[1]);

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/src/Events'));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                preg_match_all("/->trans\\('((?:[^'\\\\]|\\\\.)*)'/", (string) file_get_contents($file->getPathname()), $matches);
                $strings = array_merge($strings, $matches[1]);
            }
        }

        $strings = array_values(array_unique(array_map('stripslashes', $strings)));
        sort($strings);

        return $strings;
    }

    /**
     * @return array<string, string> source => target, sorted by source
     */
    private function catalogue()
    {
        $xml = simplexml_load_file(dirname(__DIR__, 3) . '/' . self::CATALOGUE);
        self::assertNotFalse($xml);

        $units = [];
        foreach ($xml->file->body->{'trans-unit'} as $unit) {
            $units[(string) $unit->source] = (string) $unit->target;
        }
        ksort($units);

        return $units;
    }
}
