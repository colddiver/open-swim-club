<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\RoleDirectory;

/**
 * Who can do what on this site, and how to change it.
 *
 * A reference rather than a form. Two of the five roles are set on an account and three are
 * consequences of club data, so there is no single screen that could edit them all -- what this
 * one does instead is say, for each role, exactly where it comes from and which screen controls
 * it. That question had no answer anywhere before, and the guess people made was Groups, which
 * grant nothing at all.
 */
class PermissionsController extends AppController
{
    public function index(): void
    {
        $directory = new RoleDirectory();

        $roles = [];
        foreach ($directory->roles() as $role) {
            $role['holders'] = $directory->holders($role['key']);
            $roles[] = $role;
        }

        $this->set('roles', $roles);
        $this->set('groups', $directory->groups());
        $this->set('accountKind', RoleDirectory::ACCOUNT);
    }
}
