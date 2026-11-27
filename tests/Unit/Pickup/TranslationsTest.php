<?php

namespace Connectato\PrestaShop\Tests\Unit\Pickup;

use PHPUnit\Framework\TestCase;

/**
 * Every string of the area has its Romanian in the area's catalogue, and
 * the catalogue holds nothing else: no en or em dash, straight quotes.
 */
final class TranslationsTest extends TestCase
{
    public const CATALOGUE = 'translations/ro-RO/ModulesConnectatoPickup.ro-RO.xlf';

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
        $strings = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(dirname(__DIR__, 3) . '/src/Pickup'));
        foreach ($files as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                preg_match_all("/->trans\\('((?:[^'\\\\]|\\\\.)*)', \\[\\], self::DOMAIN\\)/", (string) file_get_contents($file->getPathname()), $matches);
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
            self::assertSame(md5((string) $unit->source), (string) $unit['id']);
            $units[(string) $unit->source] = (string) $unit->target;
        }
        ksort($units);

        return $units;
    }
}
