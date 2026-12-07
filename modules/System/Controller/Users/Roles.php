<?php

namespace System\Controller\Users;

use App\Controller\App;
use ArrayObject;

class Roles extends App {

    protected function before() {

        if (!$this->isAllowed('app/roles/manage')) {
            $this->stop(401);
        }
    }

    public function index() {
        return $this->render('system:views/users/roles/index.php');
    }

    public function role($id = null) {

        if (!$id) {
            return $this->stop(['error' => 'Role id is missing'], 412);
        }

        $role = $this->app->dataStorage->findOne('system/roles', ['_id' => $id]);

        if (!$role) {
            return false;
        }

        $this->checkAndLockResource($id);

        $role['permissions'] = new ArrayObject($role['permissions']);
        $role['expressions'] = new ArrayObject($role['expressions'] ?? []);

        return $this->render('system:views/users/roles/role.php', \compact('role'));
    }

    public function create() {

        $role = [
            'appid' => '',
            'name'  => '',
            'info'  => '',
            'permissions' => new ArrayObject([]),
            'expressions' => new ArrayObject([])
        ];

        return $this->render('system:views/users/roles/role.php', \compact('role'));
    }

    public function remove() {

        $this->hasValidCsrfToken(true);

        $role = $this->param('role');

        if (!$role || !\is_array($role) || !isset($role['_id'])) {
            return $this->stop(['error' => 'Role is missing'], 412);
        }

        // ids are plain strings - never accept query operators (e.g. {"$in": [...]}) as id
        if (!\is_string($role['_id']) || $role['_id'] === '') {
            return $this->stop(['error' => 'Invalid role id'], 412);
        }

        $existing = $this->app->dataStorage->findOne('system/roles', ['_id' => $role['_id']]);

        if (!$existing) {
            return $this->stop(['error' => 'Role not found'], 404);
        }

        $appid = \strtolower(\trim((string)($existing['appid'] ?? '')));

        if ($appid === '' || $appid === 'admin') {
            return $this->stop(['error' => 'Permission denied'], 403);
        }

        if (!$this->helper('acl')->isSuperAdmin() && !$this->canManageRolePermissions($existing['permissions'] ?? [])) {
            return $this->stop(['error' => 'Permission denied'], 403);
        }

        $this->app->dataStorage->remove('system/roles', ['_id' => $existing['_id']]);
        $this->app->dataStorage->update('system/users', ['role' => $existing['appid']], ['role' => 'user']);
        $this->app->dataStorage->update('system/api_keys', ['role' => $existing['appid']], ['role' => null]);

        $this->cache();
        $this->helper('api')->cache();

        return ['success' => true];
    }

    public function save() {

        $this->hasValidCsrfToken(true);

        $role = $this->param('role');

        if (!$role || !\is_array($role)) {
            return $this->stop(['error' => 'Role data is missing'], 412);
        }

        // ids are plain strings - never accept query operators (e.g. {"$in": [...]}) as id
        if (isset($role['_id']) && (!\is_string($role['_id']) || $role['_id'] === '')) {
            return $this->stop(['error' => 'Invalid role id'], 412);
        }

        $role['_modified'] = \time();
        $isUpdate = isset($role['_id']);
        $isSuperAdmin = $this->helper('acl')->isSuperAdmin();
        $existing = null;

        if ($isUpdate) {
            $existing = $this->app->dataStorage->findOne('system/roles', ['_id' => $role['_id']]);

            if (!$existing) {
                return $this->stop(['error' => 'Role not found'], 404);
            }

            if (!$isSuperAdmin && !$this->canManageRolePermissions($existing['permissions'] ?? [])) {
                return $this->stop(['error' => 'Permission denied'], 403);
            }
        } else {
            $role['_created'] = $role['_modified'];
        }

        if (!isset($role['appid']) || !\trim((string)$role['appid'])) {
            return $this->stop(['error' => 'appid required'], 412);
        }

        foreach (['appid', 'name', 'info'] as $key) {
            $role[$key] = \strip_tags(\trim((string)($role[$key] ?? '')));
        }

        $role['appid'] = \strtolower($role['appid']);

        // admin role is protected (superadmin)
        if ($role['appid'] === 'admin') {
            return $this->app->stop(['error' => 'appid is already used!'], 412);
        }

        // unique check

        $_role = $this->app->dataStorage->findOne('system/roles', ['appid' => $role['appid']]);

        if ($_role && (!isset($role['_id']) || $role['_id'] != $_role['_id'])) {
            return $this->app->stop(['error' => 'appid is already used!'], 412);
        }

        // cleanup permissions
        if (isset($role['permissions']) && \is_array($role['permissions'])) {

            foreach ($role['permissions'] as $key => $value) {
                if (!$value) unset($role['permissions'][$key]);
            }
        } else {
            $role['permissions'] = [];
        }

        // prevent privilege escalation: non-super-admins may only grant permissions they hold
        if (!$isSuperAdmin && !$this->canManageRolePermissions($role['permissions'])) {
            return $this->stop(['error' => 'Permission denied: cannot grant permissions you do not hold'], 403);
        }

        // cleanup expressions
        if (isset($role['expressions']) && \is_array($role['expressions'])) {

            foreach ($role['expressions'] as $key => &$entry) {

                if (!\is_array($entry) || empty(\trim((string)($entry['expr'] ?? '')))) {
                    unset($role['expressions'][$key]);
                    continue;
                }

                if (empty($role['permissions'][$key])) {
                    unset($role['expressions'][$key]);
                    continue;
                }

                // strip empty msg
                if (isset($entry['msg']) && !\trim((string)$entry['msg'])) {
                    unset($entry['msg']);
                }
            }

            unset($entry);

        } else {
            $role['expressions'] = [];
        }

        $this->app->trigger('app.roles.save', [&$role, $isUpdate]);

        // always write to the record the permission checks above were done against
        if ($existing) {
            $role['_id'] = $existing['_id'];
        }

        $this->app->dataStorage->save('system/roles', $role);

        $role = $this->app->dataStorage->findOne('system/roles', ['_id' => $role['_id']]);

        $role['permissions'] = new ArrayObject($role['permissions']);
        $role['expressions'] = new ArrayObject($role['expressions'] ?? []);

        $this->cache();

        return $role;
    }

    public function load() {

        $this->helper('session')->close();

        $roles = $this->app->dataStorage->find('system/roles', [
            'sort' => ['name' => 1]
        ])->toArray();

        return $roles;
    }

    protected function canManageRolePermissions(array $permissions): bool {

        foreach ($permissions as $permission => $enabled) {
            if ($enabled && !$this->isAllowed((string)$permission)) {
                return false;
            }
        }

        return true;
    }

    protected function cache() {
        $this->helper('acl')->cache();
    }

}
