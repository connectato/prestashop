<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * Replaces the module's files with a release's, never touching them before
 * the release is proven: downloaded, its signature checked, its zip one
 * `connectato/` folder of safe entries, extracted beside the live folder by
 * PrestaShop's Tools::ZipExtract, its version (main class and config.xml)
 * the release's and higher than the one on disk. Then two renames swap the
 * folders, the first put back if the second fails, and opcache forgets the
 * old code.
 *
 * It never runs the upgrade scripts nor writes the version PrestaShop
 * records: PrestaShop's own upgrade does both, in a request that loads the
 * new code (UpdatePanel hands over to the Module Manager's upgrade).
 *
 * The swap leaves no file of the old version behind; a zip uploaded in the
 * Module Manager (or the Addons build) is copied over the old files, which
 * stay. So each upgrade script deletes the files its release dropped
 * (`upgrade/upgrade-X.Y.Z.php`: an idempotent unlink of each path under
 * the module's own folder).
 */
final class Updater
{
    /** @var Installation */
    private $installation;

    /** @var ReleaseChannel */
    private $channel;

    /** @var Downloader */
    private $downloader;

    /** @var ReleaseSignature */
    private $signature;

    /** @var Files */
    private $files;

    public function __construct(Installation $installation, ReleaseChannel $channel, Downloader $downloader, ReleaseSignature $signature, Files $files)
    {
        $this->installation = $installation;
        $this->channel = $channel;
        $this->downloader = $downloader;
        $this->signature = $signature;
        $this->files = $files;
    }

    /**
     * Why no update can run on this shop, before anything is downloaded.
     *
     * @return UpdateResult|null null when one can
     */
    public function refusal()
    {
        if (!ReleaseSignature::supported() || !class_exists(\ZipArchive::class)) {
            return UpdateResult::failed(UpdateResult::UNSUPPORTED);
        }

        if ($this->installation->isComposerManaged()) {
            return UpdateResult::failed(UpdateResult::COMPOSER);
        }

        if (!$this->installation->isWritable()) {
            return UpdateResult::failed(UpdateResult::NOT_WRITABLE);
        }

        return null;
    }

    /**
     * @return UpdateResult
     */
    public function update(Release $release)
    {
        $refusal = $this->refusal();

        if ($refusal !== null) {
            return $refusal;
        }

        if (!$release->isNewerThan($this->installation->installedVersion())) {
            return UpdateResult::failed(UpdateResult::NOT_NEWER);
        }

        $archive = $this->downloader->get($this->channel->asset($release->tag(), GitHubReleases::ARCHIVE));
        $signature = $this->downloader->get($this->channel->asset($release->tag(), GitHubReleases::SIGNATURE));

        if ($archive === null || $signature === null) {
            return UpdateResult::failed(UpdateResult::DOWNLOAD);
        }

        if (!$this->signature->verifies($archive, $signature)) {
            return UpdateResult::failed(UpdateResult::SIGNATURE);
        }

        $work = $this->installation->newWorkDir();

        if ($work === null) {
            return UpdateResult::failed(UpdateResult::NOT_WRITABLE);
        }

        $result = $this->stageAndSwap($release, $archive, $work);

        if ($result->failure() !== UpdateResult::ROLLBACK) {
            Tree::remove($work);
        }

        return $result;
    }

    /**
     * @param string $archive
     * @param string $work
     *
     * @return UpdateResult
     */
    private function stageAndSwap(Release $release, $archive, $work)
    {
        $name = $this->installation->name();
        $zip = $work . '/' . GitHubReleases::ARCHIVE;

        if (file_put_contents($zip, $archive) !== strlen($archive)) {
            return UpdateResult::failed(UpdateResult::NOT_WRITABLE);
        }

        if (!ArchiveCheck::isModuleFolder($zip, $name) || !\Tools::ZipExtract($zip, $work)) {
            return UpdateResult::failed(UpdateResult::ARCHIVE);
        }

        $staged = $work . '/' . $name;
        $live = $this->installation->moduleDir();

        if (PackageVersion::fromMainFile($staged . '/' . $name . '.php') !== $release->version()
            || PackageVersion::fromConfigXml($staged . '/config.xml') !== $release->version()) {
            return UpdateResult::failed(UpdateResult::PACKAGE);
        }

        // Read again from disk: another update may have run meanwhile.
        if (!$release->isNewerThan($this->installation->installedVersion())) {
            return UpdateResult::failed(UpdateResult::NOT_NEWER);
        }

        $code = Tree::phpFiles($live);
        $previous = $work . '/previous';

        if (!$this->files->rename($live, $previous)) {
            return UpdateResult::failed(UpdateResult::SWAP);
        }

        if (!$this->files->rename($staged, $live)) {
            if (!$this->files->rename($previous, $live)) {
                return UpdateResult::failed(UpdateResult::ROLLBACK, $previous);
            }

            return UpdateResult::failed(UpdateResult::SWAP);
        }

        Tree::invalidateOpcache(array_values(array_unique(array_merge($code, Tree::phpFiles($live)))));

        return UpdateResult::updated();
    }
}
