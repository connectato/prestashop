<?php

namespace Connectato\PrestaShop\Update;

if (!defined('_PS_VERSION_')) {
    exit;
}

/**
 * How an update ended: the files of the new version in place, or why not.
 * Every failure but ROLLBACK leaves the module's folder as it was.
 */
final class UpdateResult
{
    public const UNSUPPORTED = 'unsupported';

    public const NOT_WRITABLE = 'not_writable';

    public const COMPOSER = 'composer';

    public const NOT_NEWER = 'not_newer';

    public const DOWNLOAD = 'download';

    public const SIGNATURE = 'signature';

    public const ARCHIVE = 'archive';

    public const PACKAGE = 'package';

    public const SWAP = 'swap';

    /** The new files could not be put in place, nor the old ones back: they are kept where detail() says. */
    public const ROLLBACK = 'rollback';

    /** @var string|null */
    private $failure;

    /** @var string */
    private $detail;

    /**
     * @param string|null $failure
     * @param string $detail
     */
    private function __construct($failure, $detail)
    {
        $this->failure = $failure;
        $this->detail = $detail;
    }

    /**
     * @return self
     */
    public static function updated()
    {
        return new self(null, '');
    }

    /**
     * @param self::* $failure
     * @param string $detail
     *
     * @return self
     */
    public static function failed($failure, $detail = '')
    {
        return new self($failure, $detail);
    }

    /**
     * @return bool
     */
    public function successful()
    {
        return $this->failure === null;
    }

    /**
     * @return string|null
     */
    public function failure()
    {
        return $this->failure;
    }

    /**
     * @return string
     */
    public function detail()
    {
        return $this->detail;
    }
}
