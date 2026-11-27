<?php

namespace Connectato\PrestaShop\Tests\Integration\Update;

use Connectato\PrestaShop\Update\UpdatePermission;
use PHPUnit\Framework\TestCase;

/**
 * Against the shop's own profiles and rights: each test's profile is
 * deleted after it, its rights with it (Profile::delete).
 */
final class UpdatePermissionTest extends TestCase
{
    /** @var \Profile|null */
    private $profile;

    protected function tearDown(): void
    {
        if ($this->profile !== null) {
            $this->profile->delete();
            \Profile::resetCacheAccesses();
        }
    }

    public function testTheSuperAdminMayUpdate(): void
    {
        self::assertTrue((new UpdatePermission())->allows(new \Employee(1)));
    }

    /**
     * @return iterable<string, array{list<string>, bool}>
     */
    public static function rights(): iterable
    {
        yield 'add and edit on the Module Manager' => [['add', 'edit'], true];
        yield 'every right' => [['view', 'add', 'edit', 'delete'], true];
        yield 'edit only' => [['view', 'edit'], false];
        yield 'add only' => [['view', 'add'], false];
        yield 'none' => [[], false];
    }

    /**
     * @dataProvider rights
     *
     * @param list<string> $rights
     */
    public function testAnotherProfileMayUpdateWithAddAndEditOnTheModuleManager(array $rights, bool $allowed): void
    {
        self::assertSame($allowed, (new UpdatePermission())->allows($this->employeeWith($rights)));
    }

    public function testNoEmployeeMayNot(): void
    {
        self::assertFalse((new UpdatePermission())->allows(new \Employee()));
    }

    /**
     * An employee (not saved) of a new profile with these rights on the
     * Module Manager.
     *
     * @param list<string> $rights
     *
     * @return \Employee
     */
    private function employeeWith(array $rights)
    {
        $profile = new \Profile();
        $profile->name = [(int) \Configuration::get('PS_LANG_DEFAULT') => 'Connectato test ' . bin2hex(random_bytes(4))];
        self::assertNotFalse($profile->add());
        $this->profile = $profile;

        $tab = (int) \Tab::getIdFromClassName(UpdatePermission::TAB);
        self::assertGreaterThan(0, $tab);
        foreach ($rights as $right) {
            self::assertSame('ok', (new \Access())->updateLgcAccess((int) $profile->id, $tab, $right, true, false));
        }
        \Profile::resetCacheAccesses();

        $employee = new \Employee();
        $employee->id = 1000000;
        $employee->id_profile = (int) $profile->id;

        return $employee;
    }
}
