<?php

/*
 * Copyright 2005 - 2025 Centreon (https://www.centreon.com/)
 *
 * Licensed under the Apache License, Version 2.0 (the "License");
 * you may not use this file except in compliance with the License.
 * You may obtain a copy of the License at
 *
 * https://www.apache.org/licenses/LICENSE-2.0
 *
 * Unless required by applicable law or agreed to in writing, software
 * distributed under the License is distributed on an "AS IS" BASIS,
 * WITHOUT WARRANTIES OR CONDITIONS OF ANY KIND, either express or implied.
 * See the License for the specific language governing permissions and
 * limitations under the License.
 *
 * For more information : contact@centreon.com
 *
 */

declare(strict_types=1);

namespace App\MonitoringConfiguration\Infrastructure\FileSystem;

use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectory;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaDirectoryStateEnum;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaFileInfo;
use App\MonitoringConfiguration\Domain\Aggregate\Media\MediaName;
use App\MonitoringConfiguration\Domain\Exception\MediaDirectoryOnDiskException;
use App\MonitoringConfiguration\Domain\Exception\MediaRootUnavailableException;
use App\MonitoringConfiguration\Domain\Exception\MediaStorageFailedException;
use App\MonitoringConfiguration\Domain\Service\MediaFileStorageInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Exception\IOException;
use Symfony\Component\Filesystem\Filesystem;

/**
 * The media root on the local file system, served as is by the web server. The exception messages name the
 * media, never the server path: the path stays in the previous exception, which only reaches the logs.
 */
final readonly class MediaFileStorage implements MediaFileStorageInterface
{
    /** Created in each new folder, so that the web server lists no directory content. */
    private const INDEX_PAGE = 'index.html';
    private const FILE_MODE = 0o644;
    private const DIRECTORY_MODE = 0o775;

    private string $rootPath;

    private Filesystem $filesystem;

    public function __construct(
        #[Autowire(param: 'monitoring_configuration.media_root_path')]
        string $rootPath,
        private LoggerInterface $logger = new NullLogger(),
    ) {
        $this->rootPath = rtrim($rootPath, '/');
        $this->filesystem = new Filesystem();
    }

    public function findFileInfo(MediaDirectory $directory, MediaName $name): ?MediaFileInfo
    {
        if (! $name->isPlainFileName() || ! $directory->isManageable()) {
            return null;
        }

        $path = $this->filePath($directory, $name);
        clearstatcache(true, $path);
        if (! is_file($path)) {
            return null;
        }

        $size = filesize($path);
        $modifiedAt = filemtime($path);
        if ($size === false || $modifiedAt === false) {
            return null;
        }

        return new MediaFileInfo($size, new \DateTimeImmutable('@' . $modifiedAt));
    }

    public function inspectDirectory(MediaDirectory $directory): MediaDirectoryStateEnum
    {
        $path = $this->directoryPath($directory);
        clearstatcache(true, $path);
        if (is_link($path)) {
            return is_dir($path) ? MediaDirectoryStateEnum::Link : MediaDirectoryStateEnum::BrokenLink;
        }

        if (! file_exists($path)) {
            return MediaDirectoryStateEnum::Missing;
        }

        // listing needs the read right, reaching a file the execute right
        if (! is_dir($path) || ! is_readable($path) || ! is_executable($path)) {
            return MediaDirectoryStateEnum::Unreadable;
        }

        return MediaDirectoryStateEnum::Readable;
    }

    public function exists(MediaDirectory $directory, MediaName $name): bool
    {
        return is_file($this->filePath($directory, $name));
    }

    public function read(MediaDirectory $directory, MediaName $name): string
    {
        $path = $this->filePath($directory, $name);
        if (! is_file($path) || ! is_readable($path)) {
            throw new MediaStorageFailedException(sprintf('The file of the image "%s/%s" cannot be read.', $directory->value, $name->value));
        }

        $content = file_get_contents($path);
        if ($content === false) {
            throw new MediaStorageFailedException(sprintf('The file of the image "%s/%s" cannot be read.', $directory->value, $name->value));
        }

        return $content;
    }

    public function write(MediaDirectory $directory, MediaName $name, string $content): void
    {
        $directoryPath = $this->directoryPath($directory);
        $failure = sprintf('The file of the image "%s/%s" cannot be written.', $directory->value, $name->value);

        try {
            if (! is_dir($directoryPath)) {
                $this->filesystem->mkdir($directoryPath, self::DIRECTORY_MODE);
            }

            // A hidden temporary file of the same directory, renamed over the target: a reader never sees a partial file.
            $temporaryPath = $this->filesystem->tempnam($directoryPath, '.upload-');
            try {
                // bytes, not characters: the content is binary
                if (file_put_contents($temporaryPath, $content) !== mb_strlen($content, '8bit')) {
                    throw new IOException('Short write.', path: $temporaryPath);
                }
                $this->filesystem->chmod($temporaryPath, self::FILE_MODE);
                $this->filesystem->rename($temporaryPath, $this->filePath($directory, $name), overwrite: true);
            } finally {
                if (is_file($temporaryPath)) {
                    $this->filesystem->remove($temporaryPath);
                }
            }
        } catch (IOException $exception) {
            throw new MediaStorageFailedException($failure . $this->causeOf($exception), previous: $exception);
        }
    }

    public function move(MediaDirectory $sourceDirectory, MediaName $sourceName, MediaDirectory $targetDirectory, MediaName $targetName): void
    {
        $source = $this->filePath($sourceDirectory, $sourceName);
        $target = $this->filePath($targetDirectory, $targetName);
        if ($source === $target) {
            return;
        }

        $failure = sprintf(
            'The file of the image "%s/%s" cannot be moved to "%s/%s".',
            $sourceDirectory->value,
            $sourceName->value,
            $targetDirectory->value,
            $targetName->value,
        );
        // the handler checked the file was there: gone since, the move must not pass for done
        if (! is_file($source) || file_exists($target)) {
            throw new MediaStorageFailedException($failure);
        }

        try {
            if (! is_dir($this->directoryPath($targetDirectory))) {
                $this->filesystem->mkdir($this->directoryPath($targetDirectory), self::DIRECTORY_MODE);
            }
            $this->filesystem->rename($source, $target);
        } catch (IOException $exception) {
            throw new MediaStorageFailedException($failure . $this->causeOf($exception), previous: $exception);
        }
    }

    public function delete(MediaDirectory $directory, MediaName $name): void
    {
        // A name legacy stored with a path names no file of the folder: its row goes, whatever it pointed to stays.
        if (! $name->isPlainFileName()) {
            $this->logger->warning('Image file left on disk: its stored name is not a plain file name', [
                'directory' => $directory->value,
                'name' => $name->value,
            ]);

            return;
        }

        $path = $this->filePath($directory, $name);
        if (! is_file($path)) {
            return;
        }

        try {
            $this->filesystem->remove($path);
        } catch (IOException $exception) {
            throw new MediaStorageFailedException(sprintf('The file of the image "%s/%s" cannot be deleted.', $directory->value, $name->value) . $this->causeOf($exception), previous: $exception);
        }
    }

    public function createDirectory(MediaDirectory $directory): void
    {
        $path = $this->directoryPath($directory);
        if (file_exists($path)) {
            throw new MediaDirectoryOnDiskException($directory);
        }

        try {
            $this->filesystem->mkdir($path, self::DIRECTORY_MODE);
            $this->filesystem->touch($path . '/' . self::INDEX_PAGE);
        } catch (IOException $exception) {
            throw new MediaStorageFailedException(sprintf('The directory of the folder "%s" cannot be created.', $directory->value) . $this->causeOf($exception), previous: $exception);
        }
    }

    public function renameDirectory(MediaDirectory $source, MediaDirectory $target): void
    {
        $sourcePath = $this->directoryPath($source);
        $targetPath = $this->directoryPath($target);
        if ($sourcePath === $targetPath) {
            return;
        }

        if (file_exists($targetPath)) {
            throw new MediaDirectoryOnDiskException($target);
        }

        // the handler checked the directory was there: gone since, the rename must not pass for done
        if (! is_dir($sourcePath)) {
            throw new MediaStorageFailedException(sprintf('The directory of the folder "%s" is missing.', $source->value));
        }

        try {
            $this->filesystem->rename($sourcePath, $targetPath);
        } catch (IOException $exception) {
            throw new MediaStorageFailedException(sprintf('The directory of the folder "%s" cannot be renamed to "%s".', $source->value, $target->value) . $this->causeOf($exception), previous: $exception);
        }
    }

    public function deleteDirectory(MediaDirectory $directory): void
    {
        $path = $this->directoryPath($directory);
        if (! file_exists($path)) {
            return;
        }

        try {
            $this->filesystem->remove($path);
        } catch (IOException $exception) {
            throw new MediaStorageFailedException(sprintf('The directory of the folder "%s" cannot be deleted.', $directory->value) . $this->causeOf($exception), previous: $exception);
        }
    }

    public function scan(): array
    {
        // a root that cannot be traversed would make every file look missing
        if (! is_dir($this->rootPath) || ! is_readable($this->rootPath) || ! is_executable($this->rootPath)) {
            throw MediaRootUnavailableException::unreadable();
        }

        $found = [];
        try {
            $root = new \DirectoryIterator($this->rootPath);
        } catch (\UnexpectedValueException $exception) {
            throw new MediaRootUnavailableException(MediaRootUnavailableException::unreadable()->getMessage(), previous: $exception);
        }

        foreach ($root as $directory) {
            if ($directory->isDot()) {
                continue;
            }
            if (! $directory->isDir()) {
                continue;
            }
            if ($directory->isLink()) {
                continue;
            }
            if (str_starts_with($directory->getFilename(), '.')) {
                continue;
            }
            try {
                if (! $directory->isReadable() || ! $directory->isExecutable()) {
                    throw new \UnexpectedValueException('Unreadable directory.');
                }
                $files = new \DirectoryIterator($directory->getPathname());
            } catch (\UnexpectedValueException) {
                // an unreadable folder lists no new file; its registered images are judged one by one
                $this->logger->warning('Image folder left out of the synchronization: it cannot be read', ['directory' => $directory->getFilename()]);

                continue;
            }

            $filenames = [];
            foreach ($files as $file) {
                $filename = $file->getFilename();
                if ($file->isFile() && ! $file->isLink() && ! str_starts_with($filename, '.') && $filename !== self::INDEX_PAGE) {
                    $filenames[] = $filename;
                }
            }
            sort($filenames);

            $found[$directory->getFilename()] = $filenames;
        }
        ksort($found);

        return $found;
    }

    public function findFreeSpace(): ?int
    {
        if (! is_dir($this->rootPath)) {
            return null;
        }

        $free = disk_free_space($this->rootPath);

        return $free === false ? null : (int) $free;
    }

    /**
     * The reason the file system gave, its paths told relative to the media root; nothing when it names another
     * place on the server.
     */
    private function causeOf(IOException $exception): string
    {
        $cause = str_replace($this->rootPath . '/', '', $exception->getMessage());

        return preg_match('#(^|[\s"\'(,])/#', $cause) === 1 ? '' : " {$cause}";
    }

    private function directoryPath(MediaDirectory $directory): string
    {
        // A directory legacy stored under a name no folder may have now is only shown, never touched.
        if (! $directory->isManageable()) {
            throw new MediaStorageFailedException(sprintf('The directory "%s" cannot be used for a file operation.', $directory->value));
        }

        // Only letters, digits, "_" and "-" are left: no way out of the media root.
        return $this->rootPath . '/' . $directory->value;
    }

    private function filePath(MediaDirectory $directory, MediaName $name): string
    {
        // A stored name comes from legacy too: refuse anything but a plain file name.
        if (! $name->isPlainFileName()) {
            throw new MediaStorageFailedException(sprintf('The image name "%s" cannot name a file.', $name->value));
        }

        return $this->directoryPath($directory) . '/' . $name->value;
    }
}
