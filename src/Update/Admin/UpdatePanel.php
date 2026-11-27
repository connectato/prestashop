<?php

namespace Connectato\PrestaShop\Update\Admin;

if (!defined('_PS_VERSION_')) {
    exit;
}

use Connectato\PrestaShop\Admin\AdminPanel;
use Connectato\PrestaShop\Admin\PageContext;
use Connectato\PrestaShop\Update\Installation;
use Connectato\PrestaShop\Update\ReleaseChannel;
use Connectato\PrestaShop\Update\UpdateCheck;
use Connectato\PrestaShop\Update\UpdatePermission;
use Connectato\PrestaShop\Update\Updater;
use Connectato\PrestaShop\Update\UpdateResult;

/**
 * The module's version, the latest release, and the update to it. Once the
 * new files are in place the page reloads on them and hands over to the
 * Module Manager's own upgrade (its route, from the browser): PrestaShop
 * runs the upgrade scripts, records the version, clears its caches.
 */
final class UpdatePanel implements AdminPanel
{
    public const DOMAIN = 'Modules.Connectato.Update';

    public const TEMPLATE = 'views/templates/admin/update.tpl';

    /** The page's parameter after an update: `finish` once the files are swapped, `upgraded` once PrestaShop upgraded. */
    public const STEP = 'connectato_update';

    /** @var UpdateCheck */
    private $check;

    /** @var Updater */
    private $updater;

    /** @var Installation */
    private $installation;

    /** @var UpdatePermission */
    private $permission;

    /** @var ReleaseChannel */
    private $channel;

    public function __construct(UpdateCheck $check, Updater $updater, Installation $installation, UpdatePermission $permission, ReleaseChannel $channel)
    {
        $this->check = $check;
        $this->updater = $updater;
        $this->installation = $installation;
        $this->permission = $permission;
        $this->channel = $channel;
    }

    public function key()
    {
        return 'update';
    }

    public function handle(PageContext $page, $action)
    {
        if ($action !== 'update') {
            return [];
        }

        if (!$this->employeeMayUpdate()) {
            return [['danger', $page->trans('The profile of this employee may not update modules.', [], self::DOMAIN)]];
        }

        $release = $this->check->latest(time());

        if ($release === null || !$release->isNewerThan($this->installation->installedVersion())) {
            return [['warning', $page->trans('No newer version is available.', [], self::DOMAIN)]];
        }

        $result = $this->updater->update($release);

        if ($result->successful()) {
            \Tools::redirectAdmin($this->stepUrl($page, 'finish'));

            return [];
        }

        return [['danger', $this->failure($page, $result, $release->version())]];
    }

    public function arrive(PageContext $page)
    {
        $installed = $this->installation->installedVersion();

        if ($page->input(self::STEP) === 'upgraded' && $installed === $this->installation->registeredVersion()) {
            return [['success', $page->trans('Connectato was updated to version %version%.', ['%version%' => $installed], self::DOMAIN)]];
        }

        return [];
    }

    public function render(PageContext $page)
    {
        $installed = $this->installation->installedVersion();
        $registered = $this->installation->registeredVersion();
        $pending = $registered !== '' && version_compare($installed, $registered, '>');
        $release = $pending ? null : $this->check->latest(time());
        $available = $release !== null && $release->isNewerThan($installed);
        $refusal = $available ? $this->updater->refusal() : null;

        return $page->render(self::TEMPLATE, $this->key(), [
            'installed' => $installed,
            'pending' => $pending,
            'finish_now' => $pending && $page->input(self::STEP) === 'finish',
            'upgrade_url' => $pending ? $this->upgradeUrl($page) : '',
            'upgraded_url' => $pending ? $this->stepUrl($page, 'upgraded') : '',
            'module' => $this->installation->name(),
            'checked' => $pending || $release !== null,
            'available' => $available,
            'latest' => $available ? $release->version() : '',
            'release_url' => $available ? $this->channel->page($release->tag()) : '',
            'allowed' => $this->employeeMayUpdate(),
            'refusal' => $refusal !== null ? $this->failure($page, $refusal, '') : '',
        ]);
    }

    /**
     * @return bool
     */
    private function employeeMayUpdate()
    {
        $context = \Context::getContext();

        return $context !== null && $context->employee instanceof \Employee && $this->permission->allows($context->employee);
    }

    /**
     * The Module Manager's upgrade action for this module (POST, with
     * PrestaShop's own token in the address).
     *
     * @return string
     */
    private function upgradeUrl(PageContext $page)
    {
        return (string) $page->link()->getAdminLink('AdminModulesSf', true, [
            'route' => 'admin_module_manage_action',
            'action' => 'upgrade',
            'module_name' => $this->installation->name(),
        ]);
    }

    /**
     * @param string $step
     *
     * @return string
     */
    private function stepUrl(PageContext $page, $step)
    {
        $url = $page->url();

        return $url . (strpos($url, '?') === false ? '?' : '&') . self::STEP . '=' . $step;
    }

    /**
     * @param string $version
     *
     * @return string
     */
    private function failure(PageContext $page, UpdateResult $result, $version)
    {
        switch ($result->failure()) {
            case UpdateResult::UNSUPPORTED:
                return $page->trans('The update needs the PHP extensions sodium and zip, which this server lacks.', [], self::DOMAIN);
            case UpdateResult::COMPOSER:
                return $page->trans('The module is installed through composer, which keeps its files.', [], self::DOMAIN);
            case UpdateResult::NOT_WRITABLE:
                return $page->trans('The web server cannot write to the modules folder.', [], self::DOMAIN);
            case UpdateResult::NOT_NEWER:
                return $page->trans('The release is not newer than the installed version; nothing was changed.', [], self::DOMAIN);
            case UpdateResult::DOWNLOAD:
                return $page->trans('The release could not be downloaded; nothing was changed.', [], self::DOMAIN);
            case UpdateResult::SIGNATURE:
                return $page->trans('The release signature does not match; nothing was changed.', [], self::DOMAIN);
            case UpdateResult::ARCHIVE:
                return $page->trans('The release zip is not a valid module archive; nothing was changed.', [], self::DOMAIN);
            case UpdateResult::PACKAGE:
                return $page->trans('The release files do not hold version %version%; nothing was changed.', ['%version%' => $version], self::DOMAIN);
            case UpdateResult::ROLLBACK:
                return $page->trans('The module files could not be replaced nor put back: the previous version is in %path%.', ['%path%' => $result->detail()], self::DOMAIN);
            default:
                return $page->trans('The module files could not be replaced; the previous version was kept.', [], self::DOMAIN);
        }
    }
}
