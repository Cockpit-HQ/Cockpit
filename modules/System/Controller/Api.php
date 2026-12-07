<?php

namespace System\Controller;

use App\Controller\App;
use ArrayObject;

class Api extends App {

    protected function before() {

        if (!$this->isAllowed('app/api/manage')) {
            return $this->stop(401);
        }
    }

    public function index() {
        return $this->render('system:views/api/index.php');
    }

    public function public() {

        $key = $this->app->dataStorage->findOne('system/api_keys', ['key' => 'public']);

        if (!$key) {

            $key = [
                'key'  => 'public',
                'name'  => 'public',
                'role'  => null,
                'meta' => new ArrayObject([])
            ];
        }

        $this->checkAndLockResource('api.settings.public');

        return $this->render('system:views/api/key.php', \compact('key'));
    }

    public function key($id = null) {

        if (!$id) {
            return $this->stop(['error' => 'key id is missing'], 412);
        }

        $key = $this->app->dataStorage->findOne('system/api_keys', ['_id' => $id]);

        if (!$key) {
            return false;
        }

        if (!$this->helper('acl')->isSuperAdmin() && ($key['role'] ?? null) === 'admin') {
            return $this->stop(403);
        }

        $this->checkAndLockResource($id);

        $key['meta'] = new ArrayObject( $key['meta']);

        return $this->render('system:views/api/key.php', \compact('key'));
    }

    public function create() {

        $key = [
            'key'  => '',
            'name'  => '',
            'role'  => null,
            'meta' => new ArrayObject([])
        ];

        return $this->render('system:views/api/key.php', \compact('key'));
    }

    public function remove() {

        $this->hasValidCsrfToken(true);

        $key = $this->param('key');

        if (!$key || !\is_array($key) || !isset($key['_id'], $key['key'])) {
            return $this->stop(['error' => 'key is missing'], 412);
        }

        // ids are plain strings - never accept query operators (e.g. {"$in": [...]}) as id
        if (!\is_string($key['_id']) || $key['_id'] === '') {
            return $this->stop(['error' => 'Invalid key id'], 412);
        }

        $existing = $this->app->dataStorage->findOne('system/api_keys', ['_id' => $key['_id']]);

        if (!$existing) {
            return $this->stop(['error' => 'Key not found'], 404);
        }

        if (!$this->helper('acl')->isSuperAdmin() && ($existing['role'] ?? null) === 'admin') {
            return $this->stop(['error' => 'Permission denied'], 403);
        }

        $this->app->dataStorage->remove('system/api_keys', ['_id' => $existing['_id']]);

        $this->app->trigger('app.keys.remove', [$existing]);

        $this->cache();

        return ['success' => true];
    }

    public function save() {

        if (!$this->app->req_is('post')) {
            return $this->stop(['error' => 'Method not allowed'], 405);
        }

        $this->hasValidCsrfToken(true);

        $key = $this->param('key');

        if (!$key || !\is_array($key)) {
            return $this->stop(['error' => 'Key data is missing'], 412);
        }

        // ids are plain strings - never accept query operators (e.g. {"$in": [...]}) as id
        if (isset($key['_id']) && (!\is_string($key['_id']) || $key['_id'] === '')) {
            return $this->stop(['error' => 'Invalid key id'], 412);
        }

        // a role is either unset or a role id string (`true` would otherwise match 'admin' in loose comparisons)
        if (isset($key['role'])) {

            if (!\is_string($key['role'])) {
                return $this->stop(['error' => 'Invalid role'], 412);
            }

            $key['role'] = \trim($key['role']);
        }

        $key['_modified'] = \time();
        $isUpdate = isset($key['_id']);
        $isSuperAdmin = $this->helper('acl')->isSuperAdmin();
        $existing = null;

        if ($isUpdate) {

            $existing = $this->app->dataStorage->findOne('system/api_keys', ['_id' => $key['_id']]);

            if (!$existing) {
                return $this->stop(['error' => 'Key not found'], 404);
            }

            if (!$isSuperAdmin && ($existing['role'] ?? null) === 'admin') {
                return $this->stop(['error' => 'Permission denied'], 403);
            }
        } else {
            $key['_created'] = $key['_modified'];
        }

        if (!$isSuperAdmin && \strtolower(\trim((string)($key['role'] ?? ''))) === 'admin') {
            return $this->stop(['error' => 'Permission denied'], 403);
        }

        if (!isset($key['key']) || !\trim((string)$key['key'])) {
            return $this->stop(['error' => 'Key required'], 412);
        }

        foreach (['key', 'name'] as $k) {
            $key[$k] = \strip_tags(\trim((string)($key[$k] ?? '')));
        }

        // unique check

        $_key = $this->app->dataStorage->findOne('system/api_keys', ['key' => $key['key']]);

        if ($_key && (!isset($key['_id']) || $key['_id'] != $_key['_id'])) {
            $this->app->stop(['error' => 'Key is already used!'], 412);
        }

        $this->app->trigger('app.api.keys.save', [&$key, $isUpdate]);

        // always write to the record the permission checks above were done against
        if ($existing) {
            $key['_id'] = $existing['_id'];
        }

        $this->app->dataStorage->save('system/api_keys', $key);

        $key = $this->app->dataStorage->findOne('system/api_keys', ['_id' => $key['_id']]);

        $key['meta'] = new ArrayObject(\is_array($key['meta']) ? $key['meta'] : []);

        $this->cache();

        return $key;
    }

    public function load() {

        $this->helper('session')->close();

        $keys = $this->app->dataStorage->find('system/api_keys', [
            'filter' => ['key' => ['$ne' => 'public']],
            'sort' => ['name' => 1]
        ])->toArray();

        // admin keys can only be viewed/edited/removed by super admins - don't expose their secrets either
        if (!$this->helper('acl')->isSuperAdmin()) {
            $keys = \array_values(\array_filter($keys, fn($key) => ($key['role'] ?? null) !== 'admin'));
        }

        return $keys;
    }

    public function openapi() {

        $this->helper('session')->close();
        $format = \strtolower($this->param('format', 'yaml'));

        $paths = [(new \Symfony\Component\Finder\Finder())->files()->in(APP_DIR.'/modules')->notPath('#vendor#')];

        if (\file_exists(APP_DIR.'/addons')) {
            $paths[] = (new \Symfony\Component\Finder\Finder())->files()->in(APP_DIR.'/addons')->notPath('#vendor#');
        }

        if ($this->app->path('#root:addons') && $this->app->path('#root:addons') !== APP_DIR.'/addons') {
            $paths[] = (new \Symfony\Component\Finder\Finder())->files()->in($this->app->path('#root:addons'))->notPath('#vendor#');
        }

        if ($this->app->path('#root:config/api')) {
            $paths[] = (new \Symfony\Component\Finder\Finder())->files()->in($this->app->path('#root:config/api'))->notPath('#vendor#');
        }

        $openapi = \OpenApi\Generator::scan($paths, ['analyser' => new \SwaggerPhp\AlternativeTokenAnalyser()]);
        
        $this->app->trigger('system.openapi.collect', [$openapi]);
        
        $output = $format === 'json' ? $openapi->toJson() : $openapi->toYaml();

        // replace placeholders
        $output = \str_replace([
            '{{ app.api.url }}',
            '{{ app.name }}',
            '{{ app.version }}',
        ], [
            $this->app->module('system')->spaceUrl('/api'),
            $this->app->retrieve('app.name'),
            $this->app->retrieve('app.version'),
        ], $output);

        $this->app->response->mime = $format === 'json' ? 'json' : 'text';

        return $output;
    }

    public function restApiViewer() {

        $this->helper('session')->close();

        $apiKey = $this->param('apiKey');

        $this->layout = 'app:layouts/canvas.php';

        $openApiUrl = $this->param('specUrl', $this->app->routeUrl('/system/api/openapi?format=json'));

        return $this->render('system:views/api/rest-api-viewer.php', \compact('openApiUrl', 'apiKey'));
    }

    public function graphqlViewer() {

        $this->helper('session')->close();

        $apiKey = $this->param('apiKey');
        $bgColor = $this->param('bgColor');
        $primaryColor = $this->param('primaryColor');
        $textColor = $this->param('textColor');

        $this->layout = 'app:layouts/raw.php';

        return $this->render('system:views/api/graphql-viewer.php', \compact('apiKey', 'bgColor', 'primaryColor', 'textColor'));
    }

    protected function cache() {
        $this->helper('api')->cache();
    }
}
