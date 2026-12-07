<?php

namespace Updater\Helper;

class Updater extends \Lime\Helper {

    protected ?string $releasesUrl = null;

    protected function initialize() {

        $this->releasesUrl = \rtrim($this->app->retrieve('updater/releasesUrl', 'https://files.getcockpit.com/releases'), '/');
    }

    /**
     * Log an updater event.
     *
     * @param string $message The log message.
     * @param string $type The log type (info, warning, error).
     * @param array|null $context Additional context data.
     */
    protected function log(string $message, string $type = 'info', ?array $context = null): void {
        $this->app->module('system')->log($message, 'updater', $type, $context);
    }

    /**
     * Update Cockpit to a specific version.
     *
     * @param string $version The version to update to (default: 'master').
     * @param string $target The target type ('core' or 'pro', default: 'core').
     * @param string|null $expectedSha256 Optional expected SHA-256 hex digest for the archive.
     * @return bool True on success, false on failure.
     */
    public function update(string $version = 'master', string $target = 'core', ?string $expectedSha256 = null): bool {

        if (!\in_array($target, ['core', 'pro'], true)) {
            throw new \InvalidArgumentException('Invalid update target!');
        }

        if (
            !\in_array($version, ['master', 'develop'], true) &&
            \preg_match('/\Av?\d+\.\d+\.\d+(?:-[a-z0-9._-]+)?\z/i', $version) !== 1
        ) {
            throw new \InvalidArgumentException('Invalid update version!');
        }

        $zipUrl = "{$this->releasesUrl}/{$version}/cockpit-{$target}.zip";

        $context = [
            'version' => $version,
            'target' => $target,
            'from_version' => APP_VERSION,
            'php_version' => PHP_VERSION,
        ];

        $this->log("Starting update to {$version} [{$target}] from " . APP_VERSION, 'info', $context);

        try {
            $this->process($zipUrl, "cockpit-{$target}", $expectedSha256);
            $this->log("Update to {$version} [{$target}] completed successfully", 'info', $context);
        } catch (\Exception $e) {
            $context['error'] = $e->getMessage();
            $this->log("Update to {$version} [{$target}] failed: {$e->getMessage()}", 'error', $context);
            throw $e;
        }

        return true;
    }

    /**
     * Get the latest release information.
     *
     * @return array The latest release information.
     */
    public function getLatestReleaseInfo() {

        $url = "{$this->releasesUrl}/latest.json";
        $contents = null;

        try {
            $contents = $this->download($url, 15);
        } catch (\Throwable $e) {
            $contents = null;
        }

        if (!$contents) {

            $meta = [
                'version' => APP_VERSION,
                'date' => \date('Y-m-d'),
                'php' => [
                    'min' => PHP_VERSION,
                ],
            ];

        } else {
            $meta = \json_decode($contents, true);
            if (!\is_array($meta)) {
                $meta = [
                    'version' => APP_VERSION,
                    'date' => \date('Y-m-d'),
                    'php' => ['min' => PHP_VERSION],
                ];
            }
        }

        $meta['notices'] = [];
        $meta['isNewVersionAvailable'] = \version_compare($meta['version'] ?? APP_VERSION, APP_VERSION, '>');

        if (isset($meta['php']['min']) && \version_compare(PHP_VERSION, $meta['php']['min'], '<')) {
            $meta['notices'][] = 'Your PHP version is too low';
        }

        return $meta;
    }

    /**
     * Download a remote resource over HTTPS with strict TLS verification and status checks.
     *
     * @param string $url
     * @param int $timeout
     * @return string
     */
    protected function download(string $url, int $timeout = 120): string {

        $parts = \parse_url($url);

        if (!$parts || \strtolower((string)($parts['scheme'] ?? '')) !== 'https' || empty($parts['host'])) {
            throw new \Exception("Refusing non-HTTPS update URL: {$url}");
        }

        $ch = \curl_init();

        \curl_setopt_array($ch, [
            \CURLOPT_URL => $url,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_FOLLOWLOCATION => true,
            \CURLOPT_MAXREDIRS => 3,
            \CURLOPT_PROTOCOLS => \CURLPROTO_HTTPS,
            \CURLOPT_REDIR_PROTOCOLS => \CURLPROTO_HTTPS,
            \CURLOPT_SSL_VERIFYPEER => true,
            \CURLOPT_SSL_VERIFYHOST => 2,
            \CURLOPT_FAILONERROR => true,
            \CURLOPT_CONNECTTIMEOUT => 15,
            \CURLOPT_TIMEOUT => $timeout,
            \CURLOPT_USERAGENT => 'Cockpit-Updater/' . APP_VERSION,
        ]);

        $data = \curl_exec($ch);
        $httpCode = (int)\curl_getinfo($ch, \CURLINFO_HTTP_CODE);
        $error = \curl_error($ch);

        if ($data === false || $httpCode !== 200 || $data === '') {
            throw new \Exception("Couldn't download {$url}" . ($error ? " ({$error})" : " (HTTP {$httpCode})") . '!');
        }

        return $data;
    }

    /**
     * Verify downloaded update archive integrity via SHA-256 checksum and/or Ed25519 signature.
     *
     * @param string $zipFile
     * @param string $zipUrl
     * @param string|null $expectedSha256
     * @return void
     */
    protected function verifyArchiveIntegrity(string $zipFile, string $zipUrl, ?string $expectedSha256 = null): void {

        $requireChecksum = (bool)$this->app->retrieve('updater/requireChecksum', false);
        $requireSignature = (bool)$this->app->retrieve('updater/requireSignature', false);
        $publicKey = $this->app->retrieve('updater/publicKey', null);
        $publicKey = \is_string($publicKey) ? \trim($publicKey) : $publicKey;

        if ($expectedSha256 === null) {

            $checksumRaw = null;

            try {
                $checksumRaw = $this->download("{$zipUrl}.sha256", 15);
            } catch (\Exception $e) {
                if ($requireChecksum) {
                    throw new \Exception('Update archive checksum verification failed: ' . $e->getMessage());
                }
            }

            // Release servers may answer missing files with an HTML page (HTTP 200),
            // so only a plain-text response is treated as a published checksum file.
            if ($checksumRaw !== null && $this->looksLikeChecksumFile($checksumRaw)) {

                $expectedSha256 = $this->parseChecksumFile($checksumRaw, \basename((string)\parse_url($zipUrl, \PHP_URL_PATH)));

                if ($expectedSha256 === null) {
                    throw new \Exception('Update archive checksum verification failed: Malformed SHA-256 checksum file!');
                }
            }

        } else {
            $expectedSha256 = \strtolower(\trim($expectedSha256));
            if (\preg_match('/\A[a-f0-9]{64}\z/', $expectedSha256) !== 1) {
                throw new \Exception('Invalid expected SHA-256 checksum format!');
            }
        }

        if ($expectedSha256 !== null) {
            $actualSha256 = \hash_file('sha256', $zipFile);
            if (!$actualSha256 || !\hash_equals($expectedSha256, \strtolower($actualSha256))) {
                throw new \Exception('Update archive SHA-256 checksum mismatch!');
            }
        } elseif ($requireChecksum) {
            throw new \Exception('Update archive SHA-256 checksum is required but missing!');
        }

        if ($publicKey || $requireSignature) {

            if (!$publicKey || !\function_exists('sodium_crypto_sign_verify_detached')) {
                throw new \Exception('Update signature verification is required but public key or sodium extension is unavailable!');
            }

            $rawKey = \preg_match('/\A[a-f0-9]{64}\z/i', (string)$publicKey)
                ? \hex2bin((string)$publicKey)
                : \base64_decode((string)$publicKey, true);

            if ($rawKey === false || \strlen($rawKey) !== \SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
                throw new \Exception('Invalid updater Ed25519 public key!');
            }

            $sigRaw = \trim($this->download("{$zipUrl}.sig", 15));
            $signature = \preg_match('/\A[a-f0-9]{128}\z/i', $sigRaw)
                ? \hex2bin($sigRaw)
                : \base64_decode($sigRaw, true);

            if ($signature === false || \strlen($signature) !== \SODIUM_CRYPTO_SIGN_BYTES) {
                throw new \Exception('Invalid update archive signature format!');
            }

            $archiveBytes = \file_get_contents($zipFile);

            if ($archiveBytes === false || !\sodium_crypto_sign_verify_detached($signature, $archiveBytes, $rawKey)) {
                throw new \Exception('Update archive cryptographic signature verification failed!');
            }
        }
    }

    /**
     * Check whether a downloaded response is a plain-text checksum file
     * (and not e.g. an HTML error or index page served with HTTP 200).
     *
     * @param string $contents
     * @return bool
     */
    protected function looksLikeChecksumFile(string $contents): bool {

        $contents = \trim($contents);

        return $contents !== ''
            && \strlen($contents) <= 4096
            && !\str_contains($contents, '<')
            && \preg_match('//u', $contents) === 1;
    }

    /**
     * Extract the SHA-256 digest from a checksum file.
     *
     * Supports a bare digest as well as `sha256sum` output (`<digest>  <file>`),
     * including multi-line files, where the line naming $fileName is used.
     *
     * @param string $contents
     * @param string $fileName
     * @return string|null Lowercase hex digest or null if none could be determined.
     */
    protected function parseChecksumFile(string $contents, string $fileName): ?string {

        $digests = [];

        foreach (\preg_split('/\R/', \trim($contents)) as $line) {

            $line = \trim($line);

            if ($line === '') {
                continue;
            }

            if (!\preg_match('/\A([a-f0-9]{64})(?:\s+\*?(.+))?\z/i', $line, $m)) {
                return null;
            }

            $digest = \strtolower($m[1]);
            $name = isset($m[2]) ? \basename(\trim($m[2])) : null;

            if ($name !== null && $name === $fileName) {
                return $digest;
            }

            $digests[] = $digest;
        }

        return \count($digests) === 1 ? $digests[0] : null;
    }

    /**
     * Safely extract a ZipArchive preventing Zip Slip and symlink escapes.
     *
     * @param \ZipArchive $zip
     * @param string $extractDir
     * @return void
     */
    protected function safeExtractZip(\ZipArchive $zip, string $extractDir): void {

        $realExtractDir = \realpath($extractDir);

        if (!$realExtractDir || !\is_dir($realExtractDir)) {
            throw new \Exception('Extract directory does not exist!');
        }

        $prefix = $realExtractDir . \DIRECTORY_SEPARATOR;

        for ($i = 0; $i < $zip->numFiles; $i++) {

            $entryName = $zip->getNameIndex($i);

            if ($entryName === false || $entryName === '' || \str_contains($entryName, "\0")) {
                throw new \Exception('Invalid entry in update archive!');
            }

            if (\str_contains($entryName, '\\') || \str_starts_with($entryName, '/') || \preg_match('/\A[a-z]:/i', $entryName)) {
                throw new \Exception("Unsafe path in update archive: {$entryName}");
            }

            // Reject symlinks stored in ZIP archives
            $opsys = 0;
            $attr = 0;
            if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX) {
                $fileType = ($attr >> 16) & 0170000;
                if ($fileType === 0120000) {
                    throw new \Exception("Symlinks are not allowed in update archive: {$entryName}");
                }
            }

            $isDir = \str_ends_with($entryName, '/');
            $trimmed = \trim($entryName, '/');

            if ($trimmed === '') {
                continue;
            }

            $segments = \explode('/', $trimmed);

            foreach ($segments as $segment) {
                if ($segment === '' || $segment === '.' || $segment === '..') {
                    throw new \Exception("Unsafe path traversal in update archive: {$entryName}");
                }
            }

            $destPath = $realExtractDir . \DIRECTORY_SEPARATOR . \implode(\DIRECTORY_SEPARATOR, $segments);

            if ($isDir) {
                if (!\is_dir($destPath) && !@\mkdir($destPath, 0755, true) && !\is_dir($destPath)) {
                    throw new \Exception("Failed to create directory: {$entryName}");
                }
                $realDest = \realpath($destPath);
                if (!$realDest || !\str_starts_with($realDest . \DIRECTORY_SEPARATOR, $prefix)) {
                    throw new \Exception("Unsafe directory destination in update archive: {$entryName}");
                }
                continue;
            }

            $parentDir = \dirname($destPath);

            if (!\is_dir($parentDir) && !@\mkdir($parentDir, 0755, true) && !\is_dir($parentDir)) {
                throw new \Exception("Failed to create parent directory for: {$entryName}");
            }

            $realParent = \realpath($parentDir);

            if (!$realParent || ($realParent !== $realExtractDir && !\str_starts_with($realParent . \DIRECTORY_SEPARATOR, $prefix))) {
                throw new \Exception("Unsafe file destination in update archive: {$entryName}");
            }

            $inStream = $zip->getStream($entryName);

            if ($inStream === false) {
                throw new \Exception("Failed to read entry from update archive: {$entryName}");
            }

            $outStream = @\fopen($realParent . \DIRECTORY_SEPARATOR . \basename($destPath), 'wb');

            if ($outStream === false) {
                \fclose($inStream);
                throw new \Exception("Failed to write extracted file: {$entryName}");
            }

            \stream_copy_to_stream($inStream, $outStream);
            \fclose($inStream);
            \fclose($outStream);
        }
    }

    /**
     * Process the update.
     *
     * @param string $zipUrl The URL of the zip file.
     * @param string $zipRoot The root directory inside the zip file.
     * @param string|null $expectedSha256 Optional expected SHA-256 hex digest.
     * @return bool True on success, false on failure.
     */
    protected function process(string $zipUrl, string $zipRoot = '/', ?string $expectedSha256 = null): bool {

        if (!\is_writable(APP_DIR)) {
            throw new \Exception("App root is not writable!");
        }

        $targetPath = APP_DIR;

        $fs = $this->app->helper('fs');
        $tempPath = \rtrim((string)$this->app->path('#tmp:'), '/\\');
        $zipRoot = \trim($zipRoot, '/');

        if (!$tempPath || !\is_dir($tempPath)) {
            throw new \Exception('Temp directory is not available!');
        }

        $workDir = "{$tempPath}/update-" . \bin2hex(\random_bytes(8));
        $zipFile = "{$workDir}/package.zip";
        $extractDir = "{$workDir}/extracted";

        if (!@\mkdir($extractDir, 0700, true)) {
            throw new \Exception('Failed to create temporary update workspace!');
        }

        try {

            $this->log("Downloading update package from {$zipUrl}");

            $archiveData = $this->download($zipUrl);

            if (!\str_starts_with($archiveData, "PK\x03\x04")) {
                throw new \Exception("Downloaded update package from {$zipUrl} is not a valid ZIP archive!");
            }

            if (\file_put_contents($zipFile, $archiveData) === false) {
                throw new \Exception("Couldn't write update archive to temp storage!");
            }

            unset($archiveData);

            $this->verifyArchiveIntegrity($zipFile, $zipUrl, $expectedSha256);

            $this->log("Download complete, extracting package");

            $zip = new \ZipArchive();

            if ($zip->open($zipFile) !== true) {
                throw new \Exception('Open zip file failed!');
            }

            try {
                $this->safeExtractZip($zip, $extractDir);
            } finally {
                $zip->close();
            }

            $sourceRoot = $zipRoot !== '' ? "{$extractDir}/{$zipRoot}" : $extractDir;
            $composerFile = "{$sourceRoot}/composer.json";

            if (!\is_file($composerFile)) {
                throw new \Exception('Invalid update package: composer.json not found!');
            }

            $this->log("Package extracted, verifying PHP compatibility");

            // check compatible php version
            $composerContents = \json_decode((string)\file_get_contents($composerFile), true);
            $phpConstraint = (string)($composerContents['require']['php'] ?? '');

            if ($phpConstraint !== '' && \preg_match('/(\d+\.\d+(?:\.\d+)?)/', $phpConstraint, $m)) {
                $requiredPhpVersion = $m[1];

                if (\version_compare(PHP_VERSION, $requiredPhpVersion, '<')) {
                    throw new \Exception("Your PHP version is not compatible with this update! PHP version {$requiredPhpVersion} or higher is required.");
                }

                $this->log("PHP compatibility verified (required: {$requiredPhpVersion}, current: " . PHP_VERSION . "), installing files");
            }

            $fs->delete("{$sourceRoot}/config");
            $fs->delete("{$sourceRoot}/storage");

            // copy files
            $fs->copy($sourceRoot, $targetPath);

            $this->log("Files installed, cleaning up");

        } finally {
            $fs->delete($workDir);
        }

        // delete modules cache
        $cache = ['#cache:modules.cache.php'];

        // delete modules cache for all spaces
        $spaces = $this->app->helper('spaces')->spaces();

        foreach ($spaces as $space) {
            $cache[] = APP_SPACES_DIR."/{$space['name']}/storage/cache/modules.cache.php";
        }

        $cacheCleared = 0;

        foreach ($cache as $file) {
            if ($this->app->path($file)) {
                $fs->delete($file);
                $cacheCleared++;
            }
        }

        // clear opcache
        if (\function_exists('opcache_reset')) {
            \opcache_reset();
            $this->log("Caches cleared ({$cacheCleared} module caches, opcache reset)");
        } else {
            $this->log("Caches cleared ({$cacheCleared} module caches)");
        }

        return true;
    }
}
