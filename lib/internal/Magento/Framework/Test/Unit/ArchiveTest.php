<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Test\Unit;

use Magento\Framework\Archive;
use Magento\Framework\Archive\Tar;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ArchiveTest extends TestCase
{
    /**
     * @var Archive
     */
    protected $archive;

    /**
     * @var string
     */
    protected $sourceFilePath;

    /**
     * @var string
     */
    protected $destinationDir;

    /**
     * @var string
     */
    protected $packed;

    /**
     * @var string
     */
    protected $unpacked;

    /**
     * @var string[]
     */
    private $temporaryDirectories = [];

    protected function setUp(): void
    {
        $this->archive = new Archive();
        $this->sourceFilePath = __DIR__ . '/_files/source.txt';
        $this->destinationDir = __DIR__ . '/_files/archives/';
    }

    protected function tearDown(): void
    {
        if (!empty($this->packed) && file_exists($this->packed)) {
            unlink($this->packed);
            $this->packed = null;
        }
        if (!empty($this->unpacked) && file_exists($this->unpacked)) {
            unlink($this->unpacked);
            $this->unpacked = null;
        }
        foreach ($this->temporaryDirectories as $directory) {
            $this->deleteDirectory($directory);
        }
        $this->temporaryDirectories = [];
    }

    /**
     * @param string $file
     * @param bool $isArchive
     */
    #[DataProvider('isArchiveProvider')]
    public function testIsArchive($file, $isArchive)
    {
        $this->assertEquals($isArchive, $this->archive->isArchive($file));
    }

    /**
     * @return array
     */
    public static function isArchiveProvider()
    {
        return [
            ['archive.tar', true],
            ['archive.gz', true],
            ['archive.gzip', true],
            ['archive.tgz', true],
            ['archive.tgzip', true],
            ['archive.bz', true],
            ['archive.bzip', true],
            ['archive.bzip2', true],
            ['archive.bz2', true],
            ['archive.tbz', true],
            ['archive.tbzip', true],
            ['archive.tbz2', true],
            ['archive.tbzip2', true],
            ['archive.txt', false],
            ['archive.php', false],
            ['archive.phtml', false],
            ['archive.js', false],
            ['archive.log', false],
        ];
    }

    /**
     * @param string $file
     * @param bool $isArchive
     */
    #[DataProvider('isTarProvider')]
    public function testIsTar($file, $isArchive)
    {
        $this->assertEquals($isArchive, $this->archive->isTar($file));
    }

    /**
     * @return array
     */
    public static function isTarProvider()
    {
        return [
            ['archive.tar', true],
            ['archive.gz', false],
            ['archive.gzip', false],
            ['archive.tgz', false],
            ['archive.tgzip', false],
            ['archive.bz', false],
            ['archive.bzip', false],
            ['archive.bzip2', false],
            ['archive.bz2', false],
            ['archive.tbz', false],
            ['archive.tbzip', false],
            ['archive.tbz2', false],
            ['archive.tbzip2', false],
            ['archive.txt', false],
            ['archive.php', false],
            ['archive.phtml', false],
            ['archive.js', false],
            ['archive.log', false],
        ];
    }

    /**
     * @param string $destinationFile
     * @param string $extensionRequired
     */
    #[DataProvider('destinationProvider')]
    public function testPackUnpackGzBz($destinationFile, $extensionRequired)
    {
        if ($extensionRequired && !extension_loaded($extensionRequired)) {
            $this->markTestSkipped("The extension '{$extensionRequired}' is not enabled.");
        }
        $this->packed = $this->archive->pack($this->sourceFilePath, $this->destinationDir . $destinationFile);

        $this->assertFileExists($this->packed);
        $this->assertEquals($this->destinationDir . $destinationFile, $this->packed);

        $this->unpacked = $this->archive->unpack($this->packed, $this->destinationDir);

        $this->assertFileExists($this->unpacked);
        $this->assertStringStartsWith($this->destinationDir, $this->unpacked);
    }

    /**
     * @return array
     */
    public static function destinationProvider()
    {
        return [
            ['archive.gz', 'zlib'],
            ['archive.gzip', 'zlib'],
            ['archive.bz', 'bz2'],
            ['archive.bzip', 'bz2'],
            ['archive.bzip2', 'bz2'],
            ['archive.bz2', 'bz2']
        ];
    }

    /**
     * @param string $destinationFile
     * @param string $extensionRequired
     */
    #[DataProvider('tarProvider')]
    public function testPackUnpackTar($destinationFile, $extensionRequired)
    {
        if ($extensionRequired && !extension_loaded($extensionRequired)) {
            $this->markTestSkipped("The extension '{$extensionRequired}' is not enabled.");
        }
        $this->packed = $this->archive->pack($this->sourceFilePath, $this->destinationDir . $destinationFile);

        $this->assertFileExists($this->packed);
        $this->assertEquals($this->destinationDir . $destinationFile, $this->packed);

        $unpacked = $this->archive->unpack($this->packed, $this->destinationDir);

        $this->unpacked = $unpacked . pathinfo($this->sourceFilePath, PATHINFO_BASENAME);

        $this->assertFileExists($this->unpacked);
        $this->assertStringStartsWith($this->destinationDir, $this->unpacked);
    }

    /**
     * @param string $destinationFile
     * @param string $extensionRequired
     */
    #[DataProvider('tarProvider')]
    public function testExtract($destinationFile, $extensionRequired)
    {
        if ($extensionRequired && !extension_loaded($extensionRequired)) {
            $this->markTestSkipped("The extension '{$extensionRequired}' is not enabled.");
        }
        $this->packed = $this->archive->pack($this->sourceFilePath, $this->destinationDir . $destinationFile);

        $this->assertFileExists($this->packed);
        $this->assertEquals($this->destinationDir . $destinationFile, $this->packed);

        $filename = pathinfo($this->sourceFilePath, PATHINFO_BASENAME);
        $this->unpacked = $this->archive->extract($filename, $this->packed, $this->destinationDir);

        $this->assertFileExists($this->unpacked);
        $this->assertStringStartsWith($this->destinationDir, $this->unpacked);
    }

    public function testUnpackTarRejectsPathTraversal(): void
    {
        $directory = $this->createTemporaryDirectory();
        $archivePath = $directory . '/archive.tar';
        file_put_contents(
            $archivePath,
            $this->createTarEntry('../outside.txt', 'outside') . str_repeat("\0", Tar::TAR_BLOCK_SIZE * 2)
        );

        $this->expectException(LocalizedException::class);
        try {
            $this->archive->unpack($archivePath, $directory . '/destination/');
        } finally {
            $this->assertFileDoesNotExist($directory . '/outside.txt');
        }
    }

    public function testUnpackTarRejectsSymlinkOutsideDestination(): void
    {
        $directory = $this->createTemporaryDirectory();
        $archivePath = $directory . '/archive.tar';
        file_put_contents(
            $archivePath,
            $this->createTarEntry('link', '', '2', '../outside.txt') . str_repeat("\0", Tar::TAR_BLOCK_SIZE * 2)
        );

        $this->expectException(LocalizedException::class);
        try {
            $this->archive->unpack($archivePath, $directory . '/destination/');
        } finally {
            $this->assertFileDoesNotExist($directory . '/destination/link');
        }
    }

    /**
     * @return array
     */
    public static function tarProvider()
    {
        return [
            ['archive.tar', ''],
            ['archive.tgz', 'zlib'],
            ['archive.tgzip', 'zlib'],
            ['archive.tbz', 'bz2'],
            ['archive.tbzip', 'bz2'],
            ['archive.tbz2', 'bz2'],
            ['archive.tbzip2', 'bz2']
        ];
    }

    private function createTemporaryDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/magento-archive-' . uniqid('', true);
        mkdir($directory, 0777, true);
        $this->temporaryDirectories[] = $directory;

        return $directory;
    }

    private function deleteDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $fileInfo) {
            if ($fileInfo->isDir() && !$fileInfo->isLink()) {
                rmdir($fileInfo->getPathname());
            } else {
                unlink($fileInfo->getPathname());
            }
        }
        rmdir($directory);
    }

    private function createTarEntry(string $name, string $data = '', string $type = '0', string $linkName = ''): string
    {
        $dataSize = $type === '0' ? strlen($data) : 0;
        $header = str_pad($name, 100, "\0")
            . str_pad('0000644', 8, "\0")
            . str_pad('0000000', 8, "\0")
            . str_pad('0000000', 8, "\0")
            . str_pad(sprintf('%011o', $dataSize), 12, "\0")
            . str_pad(sprintf('%011o', time()), 12, "\0")
            . '        '
            . $type
            . str_pad($linkName, 100, "\0")
            . 'ustar '
            . str_repeat("\0", 2)
            . str_repeat("\0", 32)
            . str_repeat("\0", 32)
            . str_repeat("\0", 8)
            . str_repeat("\0", 8)
            . str_repeat("\0", 155)
            . str_repeat("\0", 12);

        $checksum = 0;
        for ($i = 0; $i < Tar::TAR_BLOCK_SIZE; $i++) {
            $checksum += ord($header[$i]);
        }
        $header = substr_replace($header, sprintf('%06o' . "\0" . ' ', $checksum), 148, 8);

        $paddingSize = (Tar::TAR_BLOCK_SIZE - ($dataSize % Tar::TAR_BLOCK_SIZE)) % Tar::TAR_BLOCK_SIZE;

        return $header . $data . str_repeat("\0", $paddingSize);
    }
}
