<?php

namespace System\Controller;

use App\Controller\App;

class Users extends App {

    protected function before() {

        // is account view
        if ($this->context['action'] == 'user' && !\count($this->context['params'])) {
            return true;
        }

        // update current user profile
        if ($this->context['action'] == 'save') {

            $user = $this->param('user');

            if (isset($user['_id']) && $user['_id'] === $this->user['_id']) {
                return true;
            }
        }

        // check general permission to manage users
        if (!$this->isAllowed('app/users/manage')) {
            return $this->stop(401);
        }
    }

    public function index() {

        return $this->render('system:views/users/index.php');
    }

    public function user($id = null) {

        $isAccountView = !$id;

        if (!$id) {
            $id = $this->user['_id'];
        }

        $user = $this->app->dataStorage->findOne('system/users', ['_id' => $id]);

        if (!$user) {
            return false;
        }

        $isOwnAccount = ($user['_id'] === $this->user['_id']);

        if (!$isOwnAccount && !$this->helper('acl')->canManageRole($user['role'] ?? null)) {
            return $this->stop(403);
        }

        $this->checkAndLockResource($id);

        unset($user['password'], $user['_reset_token']);

        if (!$isOwnAccount) {
            unset($user['apiKey']);
            $user['twofa'] = ['enabled' => !empty($user['twofa']['enabled'])];
        }

        $languages = $this->geti18n();

        return $this->render('system:views/users/user.php', \compact('user', 'isAccountView', 'languages'));
    }

    public function create() {

        $user = [
            'active' => true,
            'user'   => '',
            'email'  => '',
            'role'   => $this->helper('acl')->isSuperAdmin() ? 'admin' : 'user',
            'theme'  => 'auto',
            'i18n'   => $this->app->helper('i18n')->locale,
            '_meta'  => new \ArrayObject([])
        ];

        $isAccountView = false;
        $languages = $this->geti18n();

        return $this->render('system:views/users/user.php', \compact('user', 'isAccountView', 'languages'));
    }

    public function save() {

        if (!$this->app->req_is('post')) {
            return $this->stop(['error' => 'Method not allowed'], 405);
        }

        $this->hasValidCsrfToken(true);

        $user = $this->param('user');
        $password = $this->param('password');
        $isUpdate = \is_array($user) && isset($user['_id']);
        $acl = $this->helper('acl');

        if (!$user || !\is_array($user)) {
            return $this->stop(['error' => 'User data is missing'], 412);
        }

        // ids are plain strings - never accept query operators (e.g. {"$in": [...]}) as id
        if (isset($user['_id']) && (!\is_string($user['_id']) || $user['_id'] === '')) {
            return $this->stop(['error' => 'Invalid user id'], 412);
        }

        // verify current logged in user
        if ($isUpdate && (!$password || !$this->app->module('system')->verifyUser($password))) {
            return $this->stop(['error' => 'User verification failed'], 412);
        }

        $existingUser = null;

        if ($isUpdate) {

            $existingUser = $this->app->dataStorage->findOne('system/users', ['_id' => $user['_id']]);

            if (!$existingUser) {
                return $this->stop(['error' => 'User not found'], 404);
            }

            if ($existingUser['_id'] !== $this->user['_id'] && !$acl->canManageRole($existingUser['role'] ?? null)) {
                return $this->stop(['error' => 'Permission denied'], 403);
            }
        }

        // never allow client to inject reset tokens
        unset($user['_reset_token']);

        // don't allow to change sensitive fields if user doesn't have permissions
        if (!$this->isAllowed('app/users/manage')) {
            unset($user['role'], $user['active'], $user['_meta']);
        }

        if (\array_key_exists('role', $user)) {

            // a role is always a role id string (`true` would otherwise match 'admin' in loose comparisons)
            if (!\is_string($user['role']) || !\trim($user['role'])) {
                return $this->stop(['error' => 'Invalid role'], 412);
            }

            $user['role'] = \trim($user['role']);
        }

        $keepsOwnRole = $existingUser && $existingUser['_id'] === $this->user['_id']
            && ($user['role'] ?? null) === ($existingUser['role'] ?? null);

        if ((!$isUpdate || isset($user['role'])) && !$keepsOwnRole && !$acl->canManageRole($user['role'] ?? null)) {
            return $this->stop(['error' => 'Permission denied'], 403);
        }

        $user['_modified'] = \time();

        if (!$isUpdate) {

            // new user needs a password
            if (!isset($user['password']) || !\trim((string)$user['password'])) {
                return $this->stop(['error' => 'User password required'], 412);
            }

            if (!isset($user['user']) || !\trim((string)$user['user'])) {
                return $this->stop(['error' => 'Username required'], 412);
            }

            if (!isset($user['email']) || !$this->helper('utils')->isEmail($user['email'])) {
                return $this->stop(['error' => 'Valid email required'], 412);
            }

            if (!isset($user['name']) || !\trim((string)$user['name'])) {
                return $this->stop(['error' => 'Name cannot be empty!'], 412);
            }

            $user['_created'] = $user['_modified'];
        }

        if (isset($user['password'])) {

            if (\strlen((string)$user['password'])) {
                $user['password'] = $this->app->hash((string)$user['password']);
            } else {
                unset($user['password']);
            }
        }

        if (isset($user['email']) && !$this->helper('utils')->isEmail($user['email'])) {
            return $this->stop(['error' => 'Valid email required'], 412);
        }

        if (isset($user['user']) && !\trim((string)$user['user'])) {
            return $this->stop(['error' => 'Username cannot be empty!'], 412);
        }

        if (isset($user['name']) && !\trim((string)$user['name'])) {
            return $this->stop(['error' => 'Name cannot be empty!'], 412);
        }

        foreach (['name', 'user', 'email'] as $key) {
            if (isset($user[$key])) {
                $user[$key] = \strip_tags(\trim((string)$user[$key]));
            } elseif ($existingUser && isset($existingUser[$key])) {
                $user[$key] = $existingUser[$key];
            }
        }

        if (\array_key_exists('i18n', $user)) {

            if ($user['i18n'] === '' || $user['i18n'] === null) {
                $user['i18n'] = 'en';
            } elseif (!\App\Helper\i18n::isValidLocale($user['i18n'])) {
                return $this->stop(['error' => 'Invalid language'], 412);
            }
        }

        // Prevent XSS via twofa.secret - never accept secret from client
        if (isset($user['twofa'])) {

            $enabled = !empty($user['twofa']['enabled']);
            $secret = $this->helper('twfa')->createSecret(160);

            if ($existingUser) {
                $secret = $existingUser['twofa']['secret'] ?? $secret;
            }

            $user['twofa'] = \compact('enabled', 'secret');
        }

        if (isset($user['_meta']) && (!\is_array($user['_meta']) || \array_is_list($user['_meta']))) {
            $user['_meta'] = new \ArrayObject([]);
        }

        // unique check

        if (isset($user['user'])) {
            $_user = $this->app->dataStorage->findOne('system/users', ['user' => $user['user']]);

            if ($_user && (!isset($user['_id']) || $user['_id'] != $_user['_id'])) {
                return $this->app->stop(['error' =>  'Username is already used!'], 412);
            }
        }

        if (isset($user['email'])) {
            $_user = $this->app->dataStorage->findOne('system/users', ['email'  => $user['email']]);

            if ($_user && (!isset($user['_id']) || $user['_id'] != $_user['_id'])) {
                return $this->app->stop(['error' =>  'Email is already used!'], 412);
            }
        }
        // --

        $this->app->trigger('app.users.save', [&$user, $isUpdate]);

        // always write to the record the permission checks above were done against
        if ($existingUser) {
            $user['_id'] = $existingUser['_id'];
        }

        $this->app->dataStorage->save('system/users', $user);

        $user = $this->app->dataStorage->findOne('system/users', ['_id' => $user['_id']]);

        unset($user['password'], $user['_reset_token']);

        if ($user['_id'] == $this->user['_id']) {
            $this->unlockResource($user['_id']);
            $this->helper('auth')->setUser($user);
            $this->checkAndLockResource($user['_id']);
        } else {
            unset($user['apiKey']);
            if (isset($user['twofa']) && \is_array($user['twofa'])) {
                $user['twofa'] = ['enabled' => !empty($user['twofa']['enabled'])];
            }
        }

        return $user;
    }

    public function remove() {

        $this->hasValidCsrfToken(true);

        $user = $this->param('user');
        $password = $this->param('password');

        if (!$user || !\is_array($user) || !isset($user['_id'])) {
            return $this->stop(['error' => 'User is missing'], 412);
        }

        // ids are plain strings - never accept query operators (e.g. {"$in": [...]}) as id
        if (!\is_string($user['_id']) || $user['_id'] === '') {
            return $this->stop(['error' => 'Invalid user id'], 412);
        }

        if ($user['_id'] === $this->user['_id']) {
            return $this->stop(['error' => "User can't delete himself"], 412);
        }

        if (!$password) {
            return $this->stop(['error' => 'Password for verification is missing'], 412);
        }

        // verify current logged in user
        if (!$this->app->module('system')->verifyUser($password)) {
            return $this->stop(['error' => 'User verification failed'], 412);
        }

        $targetUser = $this->app->dataStorage->findOne('system/users', ['_id' => $user['_id']]);

        if (!$targetUser) {
            return $this->stop(['error' => 'User not found'], 404);
        }

        if (!$this->helper('acl')->canManageRole($targetUser['role'] ?? null)) {
            return $this->stop(['error' => 'Permission denied'], 403);
        }

        $this->app->dataStorage->remove('system/users', ['_id' => $targetUser['_id']]);

        return ['success' => true];
    }

    public function load() {

        $this->helper('session')->close();
        $this->hasValidCsrfToken(true);

        $params = $this->param('options', []);
        $allowedFilterFields = ['_id', 'name', 'user', 'email', 'role', 'active', 'i18n', 'theme', '_created', '_modified'];

        if (!\is_array($params)) {
            $params = [];
        }

        // only accept known options: client projections (`fields`, e.g. aliases like {"k": "$apiKey"})
        // or sorting by arbitrary fields would leak secrets of other users
        $options = [
            'sort'   => ['user' => 1],
            'limit'  => 1
        ];

        if (isset($params['sort']) && \is_array($params['sort'])) {

            $sort = [];

            foreach ($params['sort'] as $field => $dir) {
                if (\is_string($field) && \in_array($field, $allowedFilterFields, true) && \is_numeric($dir) && \in_array((int)$dir, [1, -1], true)) {
                    $sort[$field] = (int)$dir;
                }
            }

            if (\count($sort)) {
                $options['sort'] = $sort;
            }
        }

        if (\array_key_exists('limit', $params)) {
            if (\is_numeric($params['limit']) && (int)$params['limit'] > 0) {
                $options['limit'] = (int)$params['limit'];
            } elseif ($params['limit'] === null) {
                unset($options['limit']);
            }
        }

        if (isset($params['skip']) && \is_numeric($params['skip'])) {
            $options['skip'] = \max(0, (int)$params['skip']);
        }

        if (isset($params['filter'])) {
            $options['filter'] = $params['filter'];
        }

        if (isset($params['role']) && \is_string($params['role'])) {
            $options['role'] = $params['role'];
        }

        if (isset($options['filter']) && $options['filter']) {

            if (\is_string($options['filter'])) {

                $filter = null;

                if (\preg_match('/^\{(.*)\}$/', $options['filter'])) {

                    try {
                        $decoded = json5_decode($options['filter'], true);
                        if (\is_array($decoded)) {
                            $filter = $this->sanitizeUserFilter($decoded, $allowedFilterFields);
                        }
                    } catch (\Exception $e) {}
                }

                if ($filter === null) {
                    $filter = [
                        '$or' => [
                            ['name' => ['$regex' => $options['filter']]],
                            ['user' => ['$regex' => $options['filter']]],
                            ['email' => ['$regex' => $options['filter']]],
                        ]
                    ];
                }

                $options['filter'] = $filter;

            } elseif (\is_array($options['filter'])) {
                $options['filter'] = $this->sanitizeUserFilter($options['filter'], $allowedFilterFields);
            } else {
                unset($options['filter']);
            }
        }

        if (isset($options['role']) && $options['role']) {

            if (!isset($options['filter']) || !\is_array($options['filter'])) {
                $options['filter'] = [];
            }

            $options['filter']['role'] = (string)$options['role'];
        }

        $acl = $this->helper('acl');
        if (!$acl->isSuperAdmin()) {
            $roles = \array_column($acl->roles(), 'appid');
            $roles = \array_values(\array_filter($roles, fn($role) => $acl->canManageRole($role)));
            $scope = ['_id' => $this->user['_id']];

            if ($roles) {
                $scope = ['$or' => [$scope, ['role' => ['$in' => $roles]]]];
            }

            $options['filter'] = empty($options['filter'])
                ? $scope
                : ['$and' => [$options['filter'], $scope]];
        }

        $users = $this->app->dataStorage->find('system/users', $options)->toArray();
        $count = (!isset($options['skip']) && !isset($options['limit'])) ? \count($users) : $this->app->dataStorage->count('system/users', isset($options['filter']) ? $options['filter'] : []);
        $pages = isset($options['limit']) ? \ceil($count / $options['limit']) : 1;
        $page  = 1;

        if ($pages > 1 && isset($options['skip'])) {
            $page = \ceil($options['skip'] / $options['limit']) + 1;
        }

        foreach ($users as &$user) {

            // remove 2FA settings
            unset($user['twofa']);

            $this->app->trigger('app.user.disguise', [&$user]);
        }

        return \compact('users', 'count', 'pages', 'page');
    }

    public function getSecretQRCode($secret = null, $size = 150) {

        $this->helper('session')->close();

        if (!$secret) {
            return false;
        }

        $this->app->response->mime = 'svg';

        return $this->helper('twfa')->getQRCodeImage($secret, \intval($size));
    }

    protected function sanitizeUserFilter(array $filter, array $allowedFields): array {

        $clean = [];
        $logicalOps = ['$and', '$or', '$nor'];

        foreach ($filter as $key => $val) {

            if (\in_array($key, $logicalOps, true) && \is_array($val)) {
                $clauses = [];
                foreach ($val as $clause) {
                    if (\is_array($clause)) {
                        $sanitizedClause = $this->sanitizeUserFilter($clause, $allowedFields);
                        if (!empty($sanitizedClause)) {
                            $clauses[] = $sanitizedClause;
                        }
                    }
                }
                if (!empty($clauses)) {
                    $clean[$key] = $clauses;
                }
                continue;
            }

            if (\is_string($key) && \in_array($key, $allowedFields, true)) {
                $clean[$key] = $val;
            }
        }

        return $clean;
    }

    protected function geti18n() {

        $languages = [['i18n' => 'en', 'language' => 'English']];
        $i18nFolder = '#config:i18n';

        if (!$this->helper('spaces')->isMaster() && !$this->app->path($i18nFolder)) {
            $i18nFolder = '#app:config/i18n';
        }

        foreach ($this->app->helper('fs')->ls($i18nFolder) as $dir) {

            if (!$dir->isDir() || $dir->isDot() || !\file_exists($dir->getRealPath().'/App.php')) {
                continue;
            }

            $lang     = include($dir->getRealPath().'/App.php');
            $i18n     = $dir->getBasename();
            $language = $lang['@meta']['language'] ?? $i18n;

            $languages[] = ['i18n' => $i18n, 'language'=> $language];
        }

        return $languages;
    }
}
