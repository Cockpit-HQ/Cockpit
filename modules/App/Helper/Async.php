<?php

namespace App\Helper;

use Symfony\Component\Process\PhpExecutableFinder;

/**
 * Async Helper class.
 * Use only if you know what you're doing!!!
 *
 * Usage:
 *
 * Cockpit::instance()->helper('async')->exec('
 *    sleep(10);
 *    file_put_contents(COCKPIT_DIR."/debug.txt", $test);
 * ', ['test' => 222]);
 *
 * Config:
 *
 * 'async' => [
 *     // PHP CLI binary used to run workers (default: auto-detected)
 *     'php' => '/usr/bin/php',
 *
 *     // Base URL the HTTP fallback (used when exec or a PHP CLI binary is not available) calls to start
 *     // workers. Only scheme, host and port are used, the path is derived from the install location.
 *     // Defaults to the URL of the current request, which can't be reached behind port mappings (Docker)
 *     // or HTTPS-only setups. https:// URLs are called via TLS (with certificate verification).
 *     'url' => 'http://127.0.0.1',
 * ]
 */

class Async extends \Lime\Helper {

    public $phpPath = null;

    protected ?bool $execAvailable = null;

    protected function initialize() {

        // 'aysnc/php' is the legacy (misspelled) config key, kept for backwards compatibility
        $this->phpPath = $this->app->retrieve('async/php', 'php');

        if ($this->phpPath === 'php') {
            $this->phpPath = (new PhpExecutableFinder())->find();
        }
    }

    /**
     * Execute a script asynchronously.
     *
     * @param string $script The script to execute.
     * @param array $params The parameters to pass to the script.
     * @param int $maxTime The maximum execution time in seconds.
     * @return string The process ID.
     */
    public function exec($script, $params = [], $maxTime = 60) {

        $processId = \uniqid('worker').'-'.(\time() + $maxTime);
        $fs = $this->app->helper('fs');

        // secret for the HTTP fallback: the worker stores only its hash
        $token = \bin2hex(\random_bytes(32));
        $tokenHash = \var_export(\hash('sha256', $token), true);

        $this->cleanupExpiredWorkers();

        if ($path = $this->app->path($script)) {
            $script = \file_get_contents($path);
        }

        $script = \trim($script);

        if (\substr($script, 0, 4) !== '<?php') {
            $script = "<?php ".$script;
        }

$appDir = APP_DIR;
$envDir = \rtrim($this->app->path('#root:'), '/');

$envAppVars = [
    'app_space' => $this->app->retrieve('app_space'),
    'base_route' => $this->app->retrieve('base_route'),
    'base_url' => $this->app->retrieve('base_url')
];

$script = "<?php

// started via HTTP (fallback when exec is not available)?
// exec runs (php or php-cgi) carry no request data, web requests always do
if (PHP_SAPI !== 'cli' && (isset(\$_SERVER['REQUEST_METHOD']) || isset(\$_SERVER['REQUEST_URI']) || isset(\$_SERVER['GATEWAY_INTERFACE']))) {

    // only the request sent by the async helper may run this worker
    \$token = \$_POST['token'] ?? null;

    if (!is_string(\$token) || !hash_equals({$tokenHash}, hash('sha256', \$token))) {
        http_response_code(403);
        exit;
    }

    unset(\$token);

    // the caller disconnects right after sending the request
    ignore_user_abort(true);
    session_write_close();
}

// include cockpit
include('{$appDir}/bootstrap.php');

function Cockpit() {

    static \$instance;

    if (!isset(\$instance)) {
        \$instance = Cockpit::instance('{$envDir}', ".\var_export($envAppVars, true).");
        \$GLOBALS['APP'] = \$instance;
    }

    return \$instance;
}

register_shutdown_function(function() {
    \$error = error_get_last();

    if (\$error && \$error['type'] === E_ERROR) {
        // Log fatal error
        Cockpit()->trigger('error', [\$error]);
    }

    // Delete worker script after execution
    if (file_exists(__FILE__)) unlink(__FILE__);
});

extract(".\var_export($params, true).");

?>".$script;

        $file = "#storage:tmp/async/{$processId}.php";
        $fs->write($file, $script);
        $scriptfile = $this->app->path($file);

        $this->execInBackground($scriptfile, $token);

        return $processId;
    }

    /**
     * Delete worker scripts that expired more than an hour ago
     * (left behind e.g. when a worker was never started or crashed).
     * The grace period keeps `finished()` reporting 'timeout' to pollers.
     *
     * @return void
     */
    protected function cleanupExpiredWorkers() {

        $dir = $this->app->path('#storage:tmp/async');

        if (!$dir) {
            return;
        }

        $expiredBefore = \time() - 3600;

        foreach (\glob("{$dir}/worker*-*.php") ?: [] as $file) {

            $expires = \explode('-', \basename($file, '.php'))[1] ?? '';

            if (!\ctype_digit($expires) || (int)$expires >= $expiredBefore) {
                continue;
            }

            // the debug error handler turns warnings into exceptions (even with @),
            // e.g. when a concurrent request already removed the file
            try {
                @\unlink($file);
            } catch (\Throwable $e) {
            }
        }
    }

    /**
     * Check if an asynchronous process has finished.
     *
     * @param string $processId The process ID.
     * @param mixed $error The error information (if any).
     * @return bool True if the process has finished, false otherwise.
     */
    public function finished($processId, &$error = null) {

        $processId = \str_replace('..', '', $processId);
        $file = $this->app->path("#storage:tmp/async/{$processId}.php");

        if ($file) {
            $exit = \explode('-', \basename($file, '.php'))[1];

            if (\time() > $exit) {

                // do something
                \unlink($file);
                $error = 'timeout';
                return true;
            }

            return false;
        }

        return true;
    }

    /**
     * Execute a script in the background.
     *
     * @param string $scriptfile The script file to execute.
     * @param string|null $token Secret the worker requires when started via HTTP.
     * @return void
     */
    protected function execInBackground($scriptfile, $token = null) {

        if (!$this->isExecAvailable()) {

            // fire and forget calling script
            $endpoint = $this->getWorkerEndpoint($scriptfile);

            if (!$endpoint) {
                return;
            }

            $body = \http_build_query(['async' => 1, 'token' => (string)$token]);

            $out = "POST {$endpoint['path']}?async=1 HTTP/1.1\r\n";
            $out.= "Host: {$endpoint['hostHeader']}\r\n";
            $out.= "Content-Type: application/x-www-form-urlencoded\r\n";
            $out.= "Content-Length: ".\strlen($body)."\r\n";
            $out.= "Connection: Close\r\n\r\n";
            $out.= $body;

            // fire and forget: a failed connection must not break the calling request
            // (the debug error handler turns warnings into exceptions, even with @)
            try {

                $fp = @\fsockopen(($endpoint['secure'] ? 'ssl://' : '').$endpoint['host'], $endpoint['port'], $errno, $errstr, 30);

                if ($fp) {

                    \fwrite($fp, $out);

                    if ($endpoint['secure']) {
                        $this->drainTlsSocket($fp);
                    }

                    \fclose($fp);
                }

            } catch (\Throwable $e) {
            }

            return;
        }

        $cmd = $this->phpPath." -f $scriptfile";

        if (\substr(\php_uname(), 0, 7) == 'Windows') {
            \pclose(\popen("start /B ". $cmd, "r"));
        } else {
            \exec($cmd . " > /dev/null &");
        }
    }

    /**
     * Resolve where the HTTP fallback sends the worker request.
     *
     * Uses the `async/url` config if it is a valid http(s) URL, otherwise the URL of the current request
     * (always called via plain HTTP, as before).
     *
     * @param string $scriptfile The worker script file.
     * @return array|null ['secure' => bool, 'host' => string, 'port' => int, 'hostHeader' => string, 'path' => string]
     */
    protected function getWorkerEndpoint($scriptfile) {

        $base  = $this->app->retrieve('async/url');
        $parts = (\is_string($base) && \trim($base) !== '') ? \parse_url(\trim($base)) : false;

        if ($parts && !empty($parts['host']) && \in_array(\strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {

            $secure = \strtolower($parts['scheme']) === 'https';
            $path   = $this->app->pathToUrl($scriptfile);

        } else {

            $url    = $this->app->pathToUrl($scriptfile, true);
            $parts  = $url ? \parse_url($url) : false;
            $secure = false;
            $path   = $parts['path'] ?? '/';
        }

        if (!$parts || empty($parts['host']) || !$path) {
            return null;
        }

        return [
            'secure'     => $secure,
            'host'       => $parts['host'],
            'port'       => (int)($parts['port'] ?? ($secure ? 443 : 80)),
            'hostHeader' => $parts['host'].(isset($parts['port']) ? ":{$parts['port']}" : ''),
            'path'       => $path,
        ];
    }

    /**
     * Read (and discard) what a TLS 1.3 server sends right after the handshake (session tickets).
     *
     * Closing a socket with unread data makes the kernel reset the connection, and the server then drops
     * the request it has not read yet. Waits at most $timeout seconds and stops as soon as nothing more
     * arrives, the response starts or the connection is closed.
     *
     * @param resource $fp
     * @param float $timeout
     * @return void
     */
    protected function drainTlsSocket($fp, $timeout = 0.3) {

        $protocol = \stream_get_meta_data($fp)['crypto']['protocol'] ?? '';

        // nothing is sent after the handshake before TLS 1.3
        if (\in_array($protocol, ['SSLv3', 'TLSv1', 'TLSv1.1', 'TLSv1.2'], true)) {
            return;
        }

        \stream_set_blocking($fp, false);

        $until = \microtime(true) + $timeout;
        $wait  = $timeout;

        while ($wait > 0) {

            $read = [$fp];
            $write = $except = null;

            if (!\stream_select($read, $write, $except, 0, (int)($wait * 1000000))) {
                break; // nothing (more) arrived
            }

            $data = \fread($fp, 8192);

            if ($data === false || $data !== '' || \feof($fp)) {
                break; // error, response started or connection closed
            }

            // session tickets processed: wait briefly for more records, never past the deadline
            $wait = \min(0.02, $until - \microtime(true));
        }
    }

    /**
     * Check if the exec function is available.
     *
     * @return bool True if exec is available, false otherwise.
     */
    protected function isExecAvailable() {

        // memoized: the check spawns a `php -v` process
        if ($this->execAvailable !== null) {
            return $this->execAvailable;
        }

        if (!$this->phpPath || \in_array(\strtolower(\ini_get('safe_mode')), ['on', '1'], true) || (!\function_exists('exec'))) {
            return $this->execAvailable = false;
        }

        $disabled_functions = \array_map('trim', \explode(',', \ini_get('disable_functions')));

        return $this->execAvailable = (!\in_array('exec', $disabled_functions) && \strlen(\trim(\exec($this->phpPath.' -v'))) > 0);
    }

    /**
     * Check if parallel extension is available.
     *
     * @return bool True if parallel is available, false otherwise.
     */
    public function hasParallel() {
        return \extension_loaded('parallel');
    }

    /**
     * Check if an asynchronous process is possible.
     *
     * @return bool True if an asynchronous process is possible, false otherwise.
     */
    public function possible() {
        return $this->isExecAvailable() || \function_exists('fsockopen');
    }

    /**
     * Execute one or multiple callables in parallel.
     *
     * @param callable|array $tasks The task(s) to execute.
     * @return array The results of the tasks.
     */
    public function batch($tasks) {

        if (!\is_array($tasks)) {
            $tasks = [$tasks];
        }

        $results = [];

        if ($this->hasParallel()) {

            $runtimes = [];
            $futures = [];

            // Initialize runtimes
            // We use a simple pool strategy: create as many runtimes as tasks, up to a sane limit (e.g. 8)
            $limit = 8;
            $runtimeCount = \min(\count($tasks), $limit);

            for ($i = 0; $i < $runtimeCount; $i++) {
                $runtimes[] = new \parallel\Runtime(APP_DIR.'/bootstrap.php');
            }

            // Prepare environment info
            $appDir = APP_DIR;
            $envDir = \rtrim($this->app->path('#root:'), '/');
            $envAppVars = [
                'app_space' => $this->app->retrieve('app_space'),
                'base_route' => $this->app->retrieve('base_route'),
                'base_url' => $this->app->retrieve('base_url')
            ];

            $globals = [
                'APP_SPACES_DIR' => \defined('APP_SPACES_DIR') ? APP_SPACES_DIR : null,
                'APP_DOCUMENT_ROOT' => \defined('APP_DOCUMENT_ROOT') ? APP_DOCUMENT_ROOT : null,
            ];

            $i = 0;
            foreach ($tasks as $key => $task) {

                $runtime = $runtimes[$i % \count($runtimes)];
                $i++;

                $future = $runtime->run(function($task, $appDir, $envDir, $envAppVars, $globals) {

                    // Define globals
                    foreach ($globals as $k => $v) {
                        if ($v !== null && !\defined($k)) {
                            \define($k, $v);
                        }
                    }

                    // Bootstrap inside thread
                    if (!\class_exists('Cockpit')) {
                        include($appDir.'/bootstrap.php');
                    }

                    $app = \Cockpit::instance($envDir, $envAppVars);

                    // Bind task to app instance if it's a closure
                    if ($task instanceof \Closure) {
                        $task = \Closure::bind($task, $app, $app);
                    }

                    return \call_user_func($task, $app);

                }, [$task, $appDir, $envDir, $envAppVars, $globals]);

                $futures[$key] = $future;
            }

            // Collect results
            foreach ($futures as $key => $future) {
                try {
                    $results[$key] = $future->value();
                } catch (\Throwable $e) {
                    $results[$key] = $e;
                }
            }

        } else {

            // Sequential fallback
            foreach ($tasks as $key => $task) {
                try {
                    $results[$key] = \call_user_func($task, $this->app);
                } catch (\Throwable $e) {
                    $results[$key] = $e;
                }
            }
        }

        return $results;
    }

}
