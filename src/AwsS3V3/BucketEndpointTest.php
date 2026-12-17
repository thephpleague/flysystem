<?php

declare(strict_types=1);

namespace League\Flysystem\AwsS3V3;

use Aws\MockHandler;
use Aws\Result;
use Aws\S3\S3Client;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

/**
 * @group aws
 */
class BucketEndpointTest extends TestCase
{
    public function test_it_uses_the_endpoint_bucket_once(): void
    {
        $handler = new MockHandler([new Result()]);
        $client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => false,
            'endpoint' => 'https://storage.example.org/my-bucket',
            'bucket_endpoint' => true,
            'use_path_style_endpoint' => true,
            'handler' => $handler,
        ]);

        $adapter = new AwsS3V3Adapter($client, null, 'prefix');

        self::assertTrue($adapter->fileExists('file.txt'));
        self::assertSame('my-bucket', $handler->getLastCommand()['Bucket']);
        self::assertSame('/my-bucket/prefix/file.txt', $handler->getLastRequest()->getUri()->getPath());
    }

    public function test_an_explicit_bucket_takes_precedence(): void
    {
        $client = $this->createMock(S3Client::class);
        $client->expects(self::never())->method('getConfig');
        $client->expects(self::once())->method('doesObjectExistV2')->with('explicit', 'file.txt')->willReturn(true);

        self::assertTrue((new AwsS3V3Adapter($client, 'explicit'))->fileExists('file.txt'));
    }

    /**
     * @dataProvider invalidEndpoints
     */
    public function test_it_requires_an_explicit_bucket_for_other_endpoints(bool $enabled, string $endpoint): void
    {
        $client = new S3Client([
            'version' => 'latest',
            'region' => 'us-east-1',
            'credentials' => false,
            'endpoint' => $endpoint,
            'bucket_endpoint' => $enabled,
        ]);

        $this->expectException(InvalidArgumentException::class);

        new AwsS3V3Adapter($client, null);
    }

    public static function invalidEndpoints(): iterable
    {
        yield 'disabled' => [false, 'https://storage.example.org/my-bucket'];
        yield 'no path' => [true, 'https://storage.example.org'];
        yield 'ambiguous path' => [true, 'https://storage.example.org/proxy/my-bucket'];
    }
}
