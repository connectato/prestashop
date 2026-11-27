<?php

namespace Connectato\PrestaShop\Tests\Support;

use Connectato\PrestaShop\Update\Downloader;

/**
 * GitHub's release files as a test sees them: each address answered from a
 * map, each request recorded.
 */
final class FakeDownloader implements Downloader
{
    /** @var list<string> */
    public $requests = [];

    /** @var array<string, string> */
    private $files;

    /**
     * @param array<string, string> $files address => bytes
     */
    public function __construct(array $files = [])
    {
        $this->files = $files;
    }

    public function get($url)
    {
        $this->requests[] = $url;

        return isset($this->files[$url]) ? $this->files[$url] : null;
    }
}
