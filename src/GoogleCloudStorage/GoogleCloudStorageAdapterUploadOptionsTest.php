<?php

declare(strict_types=1);

namespace League\Flysystem\GoogleCloudStorage;

use Google\Cloud\Storage\Bucket;
use League\Flysystem\Config;
use PHPUnit\Framework\TestCase;
use function array_key_exists;

/**
 * @group gcs
 */
class GoogleCloudStorageAdapterUploadOptionsTest extends TestCase
{
    /**
     * @test
     *
     * @dataProvider resumableOptionProvider
     */
    public function forwarding_the_resumable_upload_option(array $config, ?bool $expected): void
    {
        $bucket = $this->getMockBuilder(Bucket::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['upload'])
            ->getMock();

        $bucket->expects(self::once())
            ->method('upload')
            ->with(
                'contents',
                self::callback(static function (array $options) use ($expected): bool {
                    if ($expected === null) {
                        return ! array_key_exists('resumable', $options);
                    }

                    return array_key_exists('resumable', $options) && $options['resumable'] === $expected;
                })
            );

        $adapter = new GoogleCloudStorageAdapter($bucket);
        $adapter->write('path.txt', 'contents', new Config($config));
    }

    public static function resumableOptionProvider(): iterable
    {
        yield 'omitted' => [[], null];
        yield 'false' => [['resumable' => false], false];
        yield 'true' => [['resumable' => true], true];
    }
}
