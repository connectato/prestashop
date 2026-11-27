<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Transport;

/**
 * Reads the latest release from GitHub's public API, unauthenticated (60
 * calls an hour per IP, shared by every shop on the host), with a short
 * timeout. A release counts only with both files the update needs, at the
 * addresses GitHub gives a release's files.
 */
final class GitHubReleases
{
    public const ARCHIVE = 'connectato.zip';

    public const SIGNATURE = 'connectato.zip.sig';

    public const TIMEOUT_SECONDS = 5;

    /** @var Transport */
    private $transport;

    /** @var ReleaseChannel */
    private $channel;

    /** @var string */
    private $version;

    /**
     * @param string $version the module's own, named in the User-Agent GitHub requires
     */
    public function __construct(Transport $transport, ReleaseChannel $channel, $version)
    {
        $this->transport = $transport;
        $this->channel = $channel;
        $this->version = $version;
    }

    /**
     * @return Release|null null when GitHub did not answer with a usable release
     */
    public function latest()
    {
        $response = $this->transport->send('GET', $this->channel->latest(), [
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'Connectato-PrestaShop/' . $this->version,
        ], '', self::TIMEOUT_SECONDS);

        if ($response->status() !== 200) {
            return null;
        }

        $json = $response->json();
        $tag = isset($json['tag_name']) && is_string($json['tag_name']) ? $json['tag_name'] : '';
        $release = Release::fromTag($tag);

        if ($release === null || !isset($json['draft'], $json['prerelease']) || $json['draft'] !== false || $json['prerelease'] !== false) {
            return null;
        }

        $assets = isset($json['assets']) && is_array($json['assets']) ? $json['assets'] : [];

        return $this->hasAsset($assets, $tag, self::ARCHIVE) && $this->hasAsset($assets, $tag, self::SIGNATURE) ? $release : null;
    }

    /**
     * @param array<mixed> $assets
     * @param string $tag
     * @param string $name
     *
     * @return bool
     */
    private function hasAsset(array $assets, $tag, $name)
    {
        foreach ($assets as $asset) {
            if (is_array($asset) && isset($asset['name'], $asset['browser_download_url'])
                && $asset['name'] === $name
                && $asset['browser_download_url'] === $this->channel->asset($tag, $name)) {
                return true;
            }
        }

        return false;
    }
}
