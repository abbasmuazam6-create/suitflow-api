<?php

namespace Tests\Unit;

use App\Support\Access\Permissions;
use App\Support\Access\RoleTemplates;
use PHPUnit\Framework\TestCase;

class AccessCatalogueTest extends TestCase
{
    public function test_permission_names_are_unique(): void
    {
        $all = Permissions::all();

        $this->assertSame($all, array_values(array_unique($all)));
    }

    public function test_every_template_permission_exists_in_the_catalogue(): void
    {
        foreach (RoleTemplates::all() as $key => $template) {
            $unknown = array_diff($template['permissions'], Permissions::all());

            $this->assertSame([], array_values($unknown), "Template [{$key}] uses unknown permissions.");
        }
    }

    public function test_the_five_default_roles_exist(): void
    {
        $this->assertSame(
            ['business_admin', 'warehouse', 'production', 'representative', 'accountant'],
            array_keys(RoleTemplates::all()),
        );
    }

    public function test_business_admin_template_has_every_permission(): void
    {
        $this->assertEqualsCanonicalizing(
            Permissions::all(),
            RoleTemplates::all()[RoleTemplates::BUSINESS_ADMIN]['permissions'],
        );
    }
}
