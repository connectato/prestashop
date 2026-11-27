<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Api\Transport;
use Connectato\PrestaShop\Support\BaseFeature;
use Connectato\PrestaShop\Support\Container;
use Connectato\PrestaShop\Update\Admin\UpdatePanel;

/**
 * The GitHub build's own update: the latest release checked once a day on
 * the configuration page, and a one-click update to it. The Addons build
 * ships without this folder (PrestaShop Addons updates its modules itself
 * and forbids downloading code), and Features lists it only when present.
 */
final class UpdateFeature extends BaseFeature
{
    public function services(\Module $module)
    {
        return [
            ReleaseChannel::class => static function () {
                return ReleaseChannel::fromEnvironment();
            },
            GitHubReleases::class => static function (Container $container) use ($module) {
                return new GitHubReleases($container->get(Transport::class), $container->get(ReleaseChannel::class), $module->version);
            },
            UpdateCheck::class => static function (Container $container) {
                return new UpdateCheck($container->get(GitHubReleases::class));
            },
            Installation::class => static function () use ($module) {
                return Installation::inShop((string) $module->name);
            },
            Updater::class => static function (Container $container) use ($module) {
                $channel = $container->get(ReleaseChannel::class);

                return new Updater(
                    $container->get(Installation::class),
                    $channel,
                    new CurlDownloader($channel->scheme(), $module->version),
                    new ReleaseSignature(ReleaseSignature::PUBLIC_KEY),
                    new LocalFiles()
                );
            },
            UpdatePermission::class => static function () {
                return new UpdatePermission();
            },
            UpdatePanel::class => static function (Container $container) {
                return new UpdatePanel(
                    $container->get(UpdateCheck::class),
                    $container->get(Updater::class),
                    $container->get(Installation::class),
                    $container->get(UpdatePermission::class),
                    $container->get(ReleaseChannel::class)
                );
            },
        ];
    }

    public function adminPanels()
    {
        return [UpdatePanel::class];
    }

    public function uninstall(Container $container)
    {
        $container->get(UpdateCheck::class)->forget();

        return true;
    }
}
