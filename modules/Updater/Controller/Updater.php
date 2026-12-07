<?php

namespace Updater\Controller;

use App\Controller\App;
use ArrayObject;

class Updater extends App {

    protected function before() {

        if (!$this->helper('acl')->isSuperAdmin() || !$this->helper('spaces')->isMaster()) {
            return $this->stop(401);
        }

        $this->helper('session')->close();
    }

    public function index() {

        $meta = $this->helper('updater')->getLatestReleaseInfo();

        $meta['isNewVersionAvailable'] = \version_compare($meta['version'], APP_VERSION, '>');

        return $this->render('updater:views/index.php', \compact('meta'));
    }

    public function update() {

        if (!$this->app->req_is('post')) {
            return $this->stop(['error' => 'Method not allowed'], 405);
        }

        $this->hasValidCsrfToken(true);

        $version = $this->param('version', 'master');
        $target = $this->helper('license')->isProprietary() ? 'pro' : 'core';

        if (!\in_array($target, ['core', 'pro'], true)) {
            return $this->stop(['error' => 'Invalid target'], 400);
        }

        if (!\in_array($version, ['master', 'develop'], true)) {
            return $this->stop(['error' => 'Invalid version'], 400);
        }

        $user = $this->helper('auth')->getUser();

        $this->app->module('system')->log(
            "Update initiated by {$user['user']} to {$version} [{$target}]",
            'updater',
            'info',
            [
                'user' => $user['user'],
                'user_id' => $user['_id'],
                'version' => $version,
                'target' => $target,
                'from_version' => APP_VERSION,
            ]
        );

        try {
            $this->helper('updater')->update($version, $target);
        } catch (\Throwable $e) {
            // the helper already logged the failure, surface the reason in the UI
            return $this->stop(['error' => $e->getMessage()], 500);
        }

        return ['message' => 'Update successful!'];
    }
}
