<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * The latest release, asked of GitHub at most once a day for the whole
 * shop: the answer is kept 24 hours, a failure too, so a GitHub that does
 * not answer costs one slow page a day, not every page.
 */
final class UpdateCheck
{
    public const KEY = 'CONNECTATO_UPDATE_CHECK';

    public const TTL_SECONDS = 86400;

    /** @var GitHubReleases */
    private $releases;

    public function __construct(GitHubReleases $releases)
    {
        $this->releases = $releases;
    }

    /**
     * The kept answer while it is fresh, else GitHub's, kept.
     *
     * @param int $now
     *
     * @return Release|null null when the last check failed
     */
    public function latest($now)
    {
        $kept = json_decode((string) \Configuration::getGlobalValue(self::KEY), true);

        if (is_array($kept) && isset($kept['checked_at']) && is_int($kept['checked_at'])
            && $kept['checked_at'] <= $now && $now - $kept['checked_at'] < self::TTL_SECONDS) {
            return isset($kept['version']) && is_string($kept['version']) && preg_match(Release::VERSION_PATTERN, $kept['version']) === 1
                ? new Release($kept['version'])
                : null;
        }

        $release = $this->releases->latest();

        \Configuration::updateGlobalValue(self::KEY, (string) json_encode([
            'checked_at' => $now,
            'version' => $release !== null ? $release->version() : null,
        ]));

        return $release;
    }

    /**
     * @return void
     */
    public function forget()
    {
        \Configuration::deleteByName(self::KEY);
    }
}
