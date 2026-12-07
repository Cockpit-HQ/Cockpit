<?php

namespace System\Helper;

use ArrayObject, DirectoryIterator;

class Spaces extends \Lime\Helper {

    protected array $instances = [];
    protected bool $isMaster;
    protected $master = null;

    protected function initialize() {
        $this->isMaster = $this->app->path('#app:') === $this->app->path('#root:');
    }

    /**
     * Check if the current space is the master space.
     *
     * @return boolean
     */
    public function isMaster() {
        return $this->isMaster;
    }

    /* * Check if the current space is a regular space (not the master).
     *
     * @return boolean
     */
    public function isSpace() {
        return !$this->isMaster;
    }

    /**
     * Get a list of all spaces.
     *
     * @return array
     */
    public function spaces() {

        $folder = APP_SPACES_DIR;
        $spaces = [];

        if ($folder && \file_exists($folder)) {

            $dir = new DirectoryIterator($folder);
            $rootUrl = \rtrim($this->app->routeUrl('/'), '/');

            foreach ($dir as $f) {

                if (!$f->isDir() || $f->isDot()) continue;

                $name = $f->getFilename();

                // skip folders that can't be addressed as /:space (hidden folders etc.)
                if (!self::isValidSpaceName($name)) continue;
                $group = null;

                if (\file_exists($folder."/{$name}/config/config.php")) {
                    $cfg = include($folder."/{$name}/config/config.php");
                    $group = $cfg['@space']['group'] ?? null;
                }

                $spaces[] = [
                    'name' => $name,
                    'url' => "{$rootUrl}/:{$name}",
                    'group' => $group
                ];
            }
        }

        return $spaces;
    }

    /**
     * Get the master space instance.
     *
     * @return \Lime\App|null
     */
    public function master() {

        if ($this->isMaster) {
            return $this->app;
        }

        if (!$this->master) {
            $this->master = \Cockpit::instance();
        }

        return $this->master;
    }

    /**
     * Validate a space identifier.
     *
     * @param mixed $name
     * @return bool
     */
    public static function isValidSpaceName(mixed $name): bool {
        // one path segment: letters, digits, `_`, `-` and inner dots (e.g. `example.com`), never `.`/`..` or hidden names
        return \is_string($name) && \preg_match('/\A(?!.*\.\.)[a-z0-9_\-](?:[a-z0-9_.\-]*[a-z0-9_\-])?\z/i', $name) === 1;
    }

    /**
     * Folder of an existing space. A valid name is always a direct child of the spaces folder,
     * which may itself be a symlink (e.g. to a mounted volume).
     *
     * @param string $name
     * @return string|null
     */
    protected function spaceDir(string $name): ?string {

        if (!self::isValidSpaceName($name)) {
            return null;
        }

        $dir = APP_SPACES_DIR."/{$name}";

        return \is_dir($dir) ? $dir : null;
    }

    /**
     * Get a specific space instance by name.
     *
     * @param string $name The name of the space.
     * @return \Lime\App|null Returns the space instance or null if it does not exist.
     */
    public function space(string $name) {

        if (!self::isValidSpaceName($name)) {
            return null;
        }

        if (isset($this->instances[$name])) {
            return $this->instances[$name];
        }

        $dir = $this->spaceDir($name);

        if (!$dir) {
            return null;
        }

        $this->instances[$name] = \Cockpit::instance($dir, [
            'app_space' => $name,
        ]);

        return $this->instances[$name];
    }

    /**
     * Get the site URL for a specific space.
     *
     * @param string|null $name The name of the space.
     * @return string The site URL for the space.
     */
    public function getSiteUrl(?string $name = null) {

        if ($name) {
            return $this->app->getSiteUrl(true) . "/:{$name}";
        }

        if (!$this->isMaster) {
            $space = \basename(\trim($this->app->path('#root:'), '/'));
            return $this->app->getSiteUrl(true) . "/:{$space}";
        }

        return $this->app->getSiteUrl(true);
    }

    /**
     * Create a new space.
     *
     * @param string $name The name of the space.
     * @param array $options The options for the space.
     * @return array|false Returns the created space information or false on failure.
     */
    public function create(string $name, array $options = []) {

        $options = \array_merge([
            'group' => null,
            'user' => 'admin',
            'password' => 'admin',
            'email' => 'admin@admin.com',
            'datastorage' => [
                'type' => 'mongolite',
                'server' => '',
                'database' => ''
            ]
        ], $options);

        $fs = $this->app->helper('fs');
        $name = $this->app->helper('utils')->slugify(\trim($name));

        if (!self::isValidSpaceName($name)) {
            return false;
        }

        $path = APP_SPACES_DIR."/{$name}";

        // Space
        $spaceConfig = new ArrayObject([
            'sec-key' => \bin2hex(\random_bytes(32)),
            '@space' => [
                'group' => $options['group'],
            ]
        ]);

        if (\file_exists($path)) {
            return false;
        }

        if (($options['datastorage']['type'] ?? 'mongolite') == 'mongodb') {

            $server = (string)($options['datastorage']['server'] ?? '');
            $database = (string)($options['datastorage']['database'] ?? '');

            if (
                $server === '' ||
                $database === '' ||
                \preg_match('/\Amongodb(?:\+srv)?:\/\//i', $server) !== 1
            ) {
                return false;
            }

            $spaceConfig['database'] = [
                'server' => $server,
                'options' => ['db' => $database],
                'driverOptions' => []
            ];
        }

        // create env folders
        $fs->mkdir("{$path}/config");
        $fs->mkdir("{$path}/storage/cache");
        $fs->mkdir("{$path}/storage/data");
        $fs->mkdir("{$path}/storage/tmp");
        $fs->mkdir("{$path}/storage/uploads");

        $fs->write(
            "{$path}/storage/data/.htaccess",
            "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n"
        );

        $this->app->trigger('spaces.config.create', [$spaceConfig]);

        $export = $this->app->helper('utils')->var_export($spaceConfig->getArrayCopy(), true);

        // space config file
        $fs->write("{$path}/config/config.php", "<?php\n\nreturn {$export};");

        $created = \time();
        $instance = \Cockpit::instance($path);

        $user = [
            'active' => true,
            'user' => $options['user'],
            'name' => 'Admin',
            'email' => $options['email'],
            'password' => $instance->hash($options['password']),
            'i18n' => 'en',
            'role' => 'admin',
            'theme' => 'auto',
            '_modified' => $created,
            '_created' => $created
        ];

        $instance->dataStorage->save('system/users', $user);
        $instance->trigger('app.system.install');

        $this->app->trigger('spaces.spaces.created', [$name, $spaceConfig]);

        return [
            'name' => $name,
            'url' => rtrim($this->app->routeUrl('/'), '/')."/:{$name}"
        ];
    }

    /**
     * Remove a space.
     *
     * @param string $name The name of the space.
     * @return boolean Returns true on success, false on failure.
     */
    public function remove(string $name) {

        if (!self::isValidSpaceName($name)) {
            return false;
        }

        // not resolved: for a symlinked space only the link is removed, not the storage it points to
        $folder = $this->spaceDir($name);

        if (!$folder) {
            return false;
        }

        $this->app->trigger('spaces.remove', [$name]);
        $this->app->helper('fs')->delete($folder);

        unset($this->instances[$name]);

        return true;
    }
}
