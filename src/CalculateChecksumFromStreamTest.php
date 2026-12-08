<?php

declare(strict_types=1);

namespace League\Flysystem;

use Generator;
use PHPUnit\Framework\TestCase;

/**
 * @group core
 */
class CalculateChecksumFromStreamTest extends TestCase
{
    /**
     * @test
     *
     * @dataProvider incomplete_streams
     */
    public function incomplete_reads_do_not_return_checksums(bool $mounted, string $contents, string $algorithm): void
    {
        [$reader, $writer] = $this->createStream($contents, false);

        try {
            $this->expectException(UnableToProvideChecksum::class);
            $this->expectExceptionMessage('The stream could not be read to completion.');

            $this->checksum($reader, $mounted, $algorithm);
        } finally {
            fclose($reader);
            fclose($writer);
        }
    }

    /**
     * @test
     *
     * @dataProvider complete_streams
     */
    public function complete_streams_are_hashed(bool $mounted, string $contents, string $algorithm): void
    {
        [$reader, $writer] = $this->createStream($contents, true);

        try {
            $this->assertSame(hash($algorithm, $contents), $this->checksum($reader, $mounted, $algorithm));
        } finally {
            fclose($reader);
            fclose($writer);
        }
    }

    public static function incomplete_streams(): Generator
    {
        yield 'filesystem without received bytes' => [false, '', 'md5'];
        yield 'filesystem with a partial body' => [false, 'prefix', 'sha256'];
        yield 'mount manager without received bytes' => [true, '', 'sha256'];
        yield 'mount manager with a partial body' => [true, 'prefix', 'md5'];
    }

    public static function complete_streams(): Generator
    {
        yield from self::incomplete_streams();
        yield 'filesystem with multiple read blocks' => [false, str_repeat('contents', 2000), 'sha256'];
        yield 'mount manager with multiple read blocks' => [true, str_repeat('contents', 2000), 'md5'];
    }

    /**
     * @return array{resource, resource}
     */
    private function createStream(string $contents, bool $complete): array
    {
        $listener = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertIsResource($listener);

        try {
            $address = stream_socket_get_name($listener, false);
            $writer = stream_socket_client('tcp://' . $address, timeout: 1);
            $this->assertIsResource($writer);
            $reader = stream_socket_accept($listener, 1);
            $this->assertIsResource($reader);
        } finally {
            fclose($listener);
        }

        $this->assertSame(strlen($contents), fwrite($writer, $contents));
        stream_set_timeout($reader, 0, 20000);

        if ($complete) {
            stream_socket_shutdown($writer, STREAM_SHUT_WR);
        }

        return [$reader, $writer];
    }

    /**
     * @param resource $stream
     */
    private function checksum($stream, bool $mounted, string $algorithm): string
    {
        $adapter = $this->createMock(FilesystemAdapter::class);
        $adapter->expects($this->once())->method('readStream')->with('file.txt')->willReturn($stream);
        $filesystem = new Filesystem($adapter);

        if ($mounted) {
            return (new MountManager(['memory' => $filesystem]))->checksum(
                'memory://file.txt',
                ['checksum_algo' => $algorithm],
            );
        }

        return $filesystem->checksum('file.txt', ['checksum_algo' => $algorithm]);
    }
}
