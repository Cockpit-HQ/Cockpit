<?php

namespace System\Controller;

use App\Controller\App;

class Spaces extends App {

    protected function before() {

        if (!$this->isAllowed('app/spaces')) {
            return $this->stop(401);
        }

        if (!$this->helper('spaces')->isMaster()) {
            return $this->stop(403);
        }

        $this->helper('session')->close();
    }

    public function index() {

        return $this->render('system:views/spaces/index.php');
    }

    public function create() {

        $space = $this->param('space');

        if ($space) {

            $this->hasValidCsrfToken(true);

            if (!isset($space['name']) || !\is_string($space['name'])) {
                return $this->stop(404);
            }

            $slug = $this->app->helper('utils')->slugify(\trim($space['name']));

            if (!\System\Helper\Spaces::isValidSpaceName($slug)) {
                return $this->stop(['error' => 'Invalid space name'], 412);
            }

            if (\file_exists(APP_SPACES_DIR."/{$slug}")) {
                return $this->stop(['error' => "{$slug} already exists"], 403);
            }

            $options = $space['options'] ?? [];
            $dbOptions = $options['datastorage'] ?? $options['database'] ?? null;

            // check mongodb connection before creating space
            if (
                \is_array($dbOptions) &&
                ($dbOptions['type'] ?? null) === 'mongodb' &&
                !$this->isDatabaseConnectionValid($dbOptions)
            ) {
                return $this->stop(['error' => 'Database connection failed'], 412);
            }

            $space = $this->helper('spaces')->create($slug, $options);

            return ['success' => true, 'space' => $space];
        }

        $groups = [];

        foreach ($this->helper('spaces')->spaces() as $space) {
            if (!isset($space['group']) || !$space['group'] || \in_array($space['group'], $groups)) continue;
            $groups[] = $space['group'];
        }

        \sort($groups);

        return $this->render('system:views/spaces/create.php', \compact('groups'));
    }

    public function load() {

        return $this->helper('spaces')->spaces();
    }

    public function remove() {

        $this->hasValidCsrfToken(true);

        $password = $this->param('password');
        $space = $this->param('space');

        // verify current logged in user
        if (!$password || !$this->app->module('system')->verifyUser($password)) {
            return $this->stop(['error' => 'User verification failed'], 412);
        }

        if (!$space || !isset($space['name']) || !\System\Helper\Spaces::isValidSpaceName($space['name'])) {
            return $this->stop(['error' => 'Space is missing or invalid'], 412);
        }

        return ['success' => $this->helper('spaces')->remove($space['name'])];
    }

    public function checkDatabaseConnection() {

        $this->hasValidCsrfToken(true);

        $options = $this->param('options');

        if (
            !$options ||
            !\is_array($options) ||
            !isset($options['type']) ||
            $options['type'] !== 'mongodb'
        ) {
            return $this->stop(['error' => 'Invalid options'], 412);
        }

        if (!$this->isDatabaseConnectionValid($options)) {
            return $this->stop(['error' => 'Database connection failed'], 412);
        }

        return ['success' => true];
    }

    protected function isDatabaseConnectionValid(array $options) {

        $server = \is_string($options['server'] ?? null) ? \trim($options['server']) : '';
        $database = \is_string($options['database'] ?? null) ? \trim($options['database']) : '';

        if ($server === '' || $database === '') {
            return false;
        }

        if (\preg_match('/\Amongodb(?:\+srv)?:\/\//i', $server) !== 1) {
            return false;
        }

        try {

            $client = new \MongoHybrid\Client($server, [
                'db' => $database,
                'connectTimeoutMS' => 3000,
                'serverSelectionTimeoutMS' => 3000,
            ]);

            $client->lstCollections();

        } catch (\Throwable $e) {
            return false;
        }

        return true;
    }
}
