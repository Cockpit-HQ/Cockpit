<?php

namespace System\Controller;

use App\Controller\App;
use ArrayObject;

/**
 * Bucket file API (/system/buckets/api/:bucket)
 *
 * Optional config (all default to the previous, open behaviour):
 *
 *   'buckets' => [
 *       // allowed upload extensions (falls back to `finder.allowed_uploads`)
 *       'allowed_uploads' => 'jpg, png, pdf',
 *       // max size per uploaded file in bytes (0 = unlimited)
 *       'max_upload_size' => 0,
 *       // bucket => permission (or list of permissions, any of them grants access; '*' = open)
 *       'permissions' => ['my-bucket' => 'my/permission'],
 *       // deny buckets without a permission mapping to everyone except super admins
 *       'strict' => false,
 *   ]
 *
 * Addons can map their buckets via the `buckets.permissions.collect` event.
 */
class Buckets extends App {

    protected $root;

    /**
     * Commands callable via the `cmd` parameter. Subclasses may extend this list.
     */
    protected array $commands = ['ls', 'createfolder', 'rename', 'removefiles', 'upload'];

    /**
     * Commands that may create the bucket folder.
     */
    protected array $writeCommands = ['createfolder', 'upload'];

    public function api(?string $bucket = null) {

        $this->helper('session')->close();
        $this->hasValidCsrfToken(true);

        $cmd = $this->param('cmd', false);

        if (!$bucket) {
            return false;
        }

        if (!\preg_match('/^[a-zA-Z0-9_-]+$/', $bucket)) {
            return $this->stop(['error' => 'Invalid bucket name'], 412);
        }

        if (!\is_string($cmd) || !\in_array($cmd, $this->commands, true) || !\method_exists($this, $cmd)) {
            return false;
        }

        if (!$this->_isBucketAccessAllowed($bucket)) {
            return $this->stop(['error' => 'Permission denied'], 401);
        }

        $this->root = "uploads://buckets/{$bucket}";

        // only create the bucket folder when something gets written into it
        if (\in_array($cmd, $this->writeCommands, true) && !$this->app->fileStorage->has($this->root)) {
            $this->app->fileStorage->createDirectory($this->root);
        }

        $this->app->response->mime = 'json';

        return $this->{$cmd}();
    }

    protected function ls() {

        $path     = $this->_getPathParameter();
        $data     = ['folders'=>[], 'files'=>[]];
        $toignore = [
            '.svn', '_svn', 'cvs', '_darcs', '.arch-params', '.monotone', '.bzr', '.git', '.hg',
            '.ds_store', '.thumb', '.idea'
        ];

        if ($path === false) {
            return $data;
        }

        $dir = $this->_bucketPath($path);
        $data['path'] = $dir;

        if ($this->app->fileStorage->has($dir)){

            foreach ($this->app->fileStorage->listContents($dir, false) as $file) {

                $path = $file->path();
                $pathInfo = \pathinfo($path);
                $isFile = $file->isFile();
                $isDir = $file->isDir();

                $filename = $pathInfo['basename'];

                if ($filename[0]=='.' && \in_array(\strtolower($filename), $toignore)) continue;

                try {
                    $mime = $isDir ? null : $this->app->fileStorage->mimeType($path);
                } catch (\Exception $e) {
                    $mime = null;
                }

                $type = match(1) {
                    \preg_match('/\.(jpg|jpeg|png|gif|svg|webp)$/i', $filename) => 'image',
                    \preg_match('/\.(mp4|mov|ogv|webv|wmv|flv|avi)$/i', $filename) => 'video',
                    \preg_match('/\.(mp3|weba|ogg|wav|flac)$/i', $filename) => 'audio',
                    \preg_match('/\.(zip|rar|7zip|gz|tar)$/i', $filename) => 'archive',
                    \preg_match('/\.(txt|htm|html|pdf|md)$/i', $filename) => 'document',
                    \preg_match('/\.(htm|html|php|css|less|js|json|md|markdown|yaml|xml|htaccess)$/i', $filename) => 'code',
                    default => 'unknown'
                };

                $data[$file->isDir() ? 'folders':'files'][] = [
                    'is_file' => $isFile,
                    'is_dir' => $isDir,
                    'name' => $filename,
                    'path' => \trim(\str_replace($this->root, '', $path), '/'),
                    'url'  => $this->app->fileStorage->getURL($path),
                    'type' => $type,
                    'size' => $isDir ? null : $this->app->helper('utils')->formatSize($file->fileSize()),
                    'filesize' => $isDir ? null : $file->fileSize(),
                    'mime' => $mime,
                    'ext'  => $isDir ? null : \strtolower($pathInfo['extension'] ?? ''),
                    'lastmodified' => $isDir ? null : \date('d.m.y H:i', $file->lastModified()),
                    'modified' => $isDir ? null : $file->lastModified(),
                ];
            }
        }

        \usort($data['folders'], fn($a, $b) => \strcasecmp($a['name'], $b['name']));
        \usort($data['files'], fn($a, $b) => \strcasecmp($a['name'], $b['name']));

        return $data;
    }

    protected function createfolder() {

        $path = $this->_getPathParameter();

        if ($path === false) return false;

        $name = $this->_normalizeItemName($this->param('name', false));
        $ret  = false;

        if ($name !== false && $this->_isValidItemName($name)) {
            $target = $this->_bucketPath(\trim($path ? "{$path}/{$name}" : $name, '/'));

            try {
                $this->app->fileStorage->createDirectory($target);
                $ret = $this->app->fileStorage->directoryExists($target);
            } catch (\Throwable $e) {
            }
        }

        return \json_encode(['success' => $ret]);
    }

    protected function rename() {

        $path = $this->_getPathParameter();

        if ($path === false) return false;
        if ($path === '') return \json_encode(['success' => false]);

        $name = $this->_normalizeItemName($this->param('name', false));
        $success = false;

        if ($name === false || !$this->_isValidItemName($name)) {
            return $this->stop(['error' => 'Invalid file name'], 412);
        }

        $source = $this->_bucketPath($path);
        $isFile = $this->app->fileStorage->fileExists($source);

        if (!$isFile && !$this->app->fileStorage->directoryExists($source)) {
            return \json_encode(['success' => false]);
        }

        if ($isFile && !$this->_isFileTypeAllowed($name)) {
            return \json_encode(['success' => false]);
        }

        $dirname = \dirname($path);
        $targetPath = $dirname === '.' ? $name : "{$dirname}/{$name}";
        $target = $this->_bucketPath($targetPath);

        try {

            // files renamed to .svg/.svgz must pass the same sanitization as uploads
            if ($isFile && $this->_isSvgName($name) && !$this->_sanitizeStoredSvg($source)) {
                return \json_encode(['success' => false]);
            }

            $this->app->fileStorage->move($source, $target);
            $success = true;
        } catch (\Throwable $e) {
        }

        return \json_encode(['success' => $success]);
    }

    protected function removefiles() {

        $paths     = (array)$this->param('paths', []);
        $deletions = [];

        foreach ($paths as $path) {

            $path = $this->_normalizeRelativePath($path);

            if ($path === false || $path === '') {
                continue;
            }

            $delpath = $this->_bucketPath($path);

            if ($this->app->fileStorage->directoryExists($delpath)) {
                $this->app->fileStorage->deleteDirectory($delpath);
            } elseif($this->app->fileStorage->has($delpath)) {
                $this->app->fileStorage->delete($delpath);
            }

            $deletions[] = $delpath;
        }

        return \json_encode(['success' => true]);
    }

    protected function upload() {

        $path = $this->_getPathParameter();

        if ($path === false) return false;

        $files      = $_FILES['files'] ?? [];
        $targetpath = $this->_bucketPath($path);
        $tmpdir     = $this->app->path('#tmp:') ?: \sys_get_temp_dir();
        $maxSize    = (int)$this->app->retrieve('buckets/max_upload_size', 0);
        $uploaded   = [];
        $failed     = [];

        $finfo = \finfo_open(FILEINFO_MIME_TYPE);

        if (isset($files['name']) && \is_array($files['name']) && $this->app->fileStorage->has($targetpath)) {

            $count = \count($files['name']);

            for ($i = 0; $i < $count; $i++) {

                $name  = (string)$files['name'][$i];
                $error = $files['error'][$i] ?? \UPLOAD_ERR_NO_FILE;
                $clean = $this->_cleanUploadName($name);
                $mime  = null;

                if ($error) {
                    $failed[] = ['file' => $name, 'error' => $error];
                    continue;
                }

                if ($finfo) {
                    $mime = \finfo_file($finfo, $files['tmp_name'][$i]) ?: null;
                }

                if ($clean === '' || !$this->_isFileTypeAllowed($clean, $mime)) {
                    $failed[] = ['file' => $name, 'error' => 'File type not allowed'];
                    continue;
                }

                if ($maxSize > 0 && (int)($files['size'][$i] ?? 0) > $maxSize) {
                    $failed[] = ['file' => $name, 'error' => 'File size exceeds limit'];
                    continue;
                }

                // never derive local paths from the client filename
                $tmpfile = \tempnam($tmpdir, 'bucket-');

                if ($tmpfile === false) {
                    $failed[] = ['file' => $name, 'error' => 'Upload failed'];
                    continue;
                }

                try {

                    if (!\move_uploaded_file($files['tmp_name'][$i], $tmpfile)) {
                        $failed[] = ['file' => $name, 'error' => 'Upload failed'];
                        continue;
                    }

                    if (($this->_isSvgName($clean) || $mime === 'image/svg+xml') && !\SVGSanitizer::sanitizeFile($tmpfile)) {
                        $failed[] = ['file' => $name, 'error' => 'SVG sanitization failed'];
                        continue;
                    }

                    $stream = \fopen($tmpfile, 'r');

                    try {
                        $this->app->fileStorage->writeStream("{$targetpath}/{$clean}", $stream, [
                            'mimetype' => $mime ?: ($finfo ? (\finfo_file($finfo, $tmpfile) ?: null) : null)
                        ]);
                    } finally {
                        if (\is_resource($stream)) {
                            \fclose($stream);
                        }
                    }

                    $uploaded[] = $name;

                } catch (\Throwable $exception) {
                    $failed[] = ['file' => $name, 'error' => 'Upload failed'];
                } finally {
                    if (\is_file($tmpfile)) {
                        @\unlink($tmpfile);
                    }
                }
            }
        }

        return \json_encode(['uploaded' => $uploaded, 'failed' => $failed]);
    }

    protected function _isBucketAccessAllowed(string $bucket): bool {

        $permissions = new ArrayObject([]);

        $this->app->trigger('buckets.permissions.collect', [$permissions]);

        // config mappings take precedence over addon defaults
        foreach ((array)$this->app->retrieve('buckets/permissions', []) as $name => $permission) {
            $permissions[$name] = $permission;
        }

        // bucket names are matched case-insensitively: `Layout-Components` must not bypass the
        // `layout-components` mapping (it is the same folder on case-insensitive filesystems)
        $byName = [];

        foreach ($permissions as $name => $permission) {
            $byName[\strtolower((string)$name)] = $permission;
        }

        $required = $byName[\strtolower($bucket)] ?? null;

        if ($required === '*') {
            return true;
        }

        if ($required === null || $required === '' || $required === []) {
            return !$this->app->retrieve('buckets/strict', false) || $this->helper('acl')->isSuperAdmin();
        }

        foreach ((array)$required as $permission) {

            // '*' in a list opens the bucket, like a plain '*'
            if ($permission === '*') {
                return true;
            }

            if (\is_string($permission) && $permission !== '' && $this->isAllowed($permission)) {
                return true;
            }
        }

        return false;
    }

    protected function _getPathParameter() {

        return $this->_normalizeRelativePath($this->param('path', false));
    }

    protected function _normalizeRelativePath(mixed $path): string|false {

        if ($path === false || $path === null) {
            return false;
        }

        $path = \trim((string)$path);

        if ($path === '' || $path === '.' || $path === '/') {
            return '';
        }

        $path = \str_replace('\\', '/', \trim($path, '/'));

        if (\str_contains($path, "\0")) {
            return false;
        }

        $parts = [];

        foreach (\explode('/', $path) as $part) {

            if ($part === '' || $part === '.') {
                continue;
            }

            if ($part === '..') {
                return false;
            }

            $parts[] = $part;
        }

        return \implode('/', $parts);
    }

    protected function _bucketPath(string $path = ''): string {
        return $path !== '' ? "{$this->root}/{$path}" : $this->root;
    }

    /**
     * Trim whitespace and strip trailing dots/spaces, which Windows drops
     * from file names (e.g. "file.php." would be stored as "file.php").
     */
    protected function _normalizeItemName(mixed $name): string|false {

        if (!\is_string($name)) {
            return false;
        }

        return \rtrim(\trim($name), " .\t\n\r\0\x0B");
    }

    protected function _cleanUploadName(string $name): string {

        $clean = (string)\preg_replace('/[^a-zA-Z0-9-_\.]/','', \str_replace(' ', '-', $name));

        return \rtrim($clean, '.');
    }

    protected function _isValidItemName(mixed $name): bool {

        if (!\is_string($name)) {
            return false;
        }

        $name = \trim($name);

        if ($name === '' || $name === '.' || $name === '..') {
            return false;
        }

        if (\str_contains($name, "\0")) {
            return false;
        }

        return !\preg_match('/[\/\\\\:*?"<>|]/', $name);
    }

    protected function _isSvgName(string $name): bool {
        return (bool)\preg_match('/\.svgz?$/i', $name);
    }

    protected function _sanitizeStoredSvg(string $path): bool {

        $contents = $this->app->fileStorage->read($path);
        $clean = \SVGSanitizer::sanitizeContents($contents);

        if (!\is_string($clean)) {
            return false;
        }

        if ($clean !== $contents) {
            $this->app->fileStorage->write($path, $clean);
        }

        return true;
    }

    protected function _isFileTypeAllowed($file, ?string $mime = null): bool {

        $file = \rtrim(\trim((string)$file), " .\t\n\r\0\x0B");
        $allowed = $this->app->retrieve('buckets/allowed_uploads', $this->app->retrieve('finder.allowed_uploads', '*'));
        $extension = \strtolower(\pathinfo($file, PATHINFO_EXTENSION));
        $forbiddenExtensions = [
            'bat', 'exe', 'sh',
            'php', 'php3', 'php4', 'php5', 'php7', 'php8',
            'phar', 'phtml', 'phps', 'pht', 'shtml',
            'htm', 'html', 'xht', 'xhtm', 'xhtml', 'htaccess',
        ];

        if (\in_array($extension, $forbiddenExtensions, true)) {
            return false;
        }

        if (!$this->_isMimeTypeAllowed($mime)) {
            return false;
        }

        $allowed = \is_array($allowed) ? $allowed : \trim((string)$allowed);

        if ($allowed == '*') {
            return true;
        }

        $allowed = \str_replace([' ', ','], ['', '|'], \preg_quote(\is_array($allowed) ? \implode(',', $allowed) : $allowed, '/'));

        return (bool)\preg_match("/\.({$allowed})$/i", $file);
    }

    protected function _isMimeTypeAllowed(?string $mime): bool {

        if (!$mime) {
            return true;
        }

        $forbiddenMimes = [
            'application/x-httpd-php',
            'application/x-php',
            'text/x-php',
            'text/html',
            'application/xhtml+xml',
        ];

        return !\in_array(\strtolower($mime), $forbiddenMimes, true);
    }

}
