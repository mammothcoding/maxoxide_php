<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use CURLFile;
use Maxoxide\ApiException;
use Maxoxide\Bot;
use Maxoxide\BotRequestStub;
use Maxoxide\CancelledException;
use Maxoxide\UploadOptions;
use Maxoxide\UploadProgress;
use Maxoxide\UploadType;
use Maxoxide\ValidationException;
use PHPUnit\Framework\TestCase;

final class UploadTest extends TestCase
{
    /** @var string[] */
    private array $temporaryFiles = [];

    protected function setUp(): void
    {
        BotRequestStub::reset();
    }

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $path) {
            @unlink($path);
        }
    }

    public function testFileMultipartUsesCurlFileAndReportsProgress(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json(['url' => 'https://upload.example.test/file']),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['token' => 'body-token']),
            'status' => 200,
            'progress' => [
                [0, 0, 10, 5],
                [0, 0, 10, 10],
            ],
        ]);
        $path = $this->temporaryFile('0123456789');
        $progress = [];
        $options = (new UploadOptions())
            ->withTimeout(91)
            ->withProgress(static function (UploadProgress $event) use (&$progress): void {
                $progress[] = $event;
            });

        $token = (new Bot('secret-token'))->uploadFileWithOptions(
            UploadType::FILE,
            $path,
            'sample.bin',
            'application/octet-stream',
            $options
        );

        $this->assertSame('body-token', $token);
        $requests = array_values(BotRequestStub::$handles);
        $this->assertCount(2, $requests);
        $upload = $requests[1];
        $this->assertSame('https://upload.example.test/file', $upload['url']);
        $this->assertSame(91, $upload['options'][CURLOPT_TIMEOUT]);
        $this->assertIsArray($upload['options'][CURLOPT_POSTFIELDS]);
        $file = $upload['options'][CURLOPT_POSTFIELDS]['data'];
        $this->assertInstanceOf(CURLFile::class, $file);
        $this->assertSame($path, $file->getFilename());
        $this->assertSame('sample.bin', $file->getPostFilename());
        $this->assertSame('application/octet-stream', $file->getMimeType());
        $this->assertNotContains('Authorization: secret-token', $upload['options'][CURLOPT_HTTPHEADER] ?? []);
        $this->assertSame(10, $progress[count($progress) - 1]->uploaded);
        $this->assertSame(100.0, $progress[count($progress) - 1]->percent);
    }

    public function testByteUploadRemainsMemoryBackedAndUnauthenticated(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json(['url' => 'https://upload.example.test/bytes']),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['token' => 'bytes-token']),
            'status' => 200,
        ]);

        $token = (new Bot('secret-token'))->uploadBytes(
            UploadType::FILE,
            "binary\x00content",
            'bytes.bin',
            'application/octet-stream'
        );

        $this->assertSame('bytes-token', $token);
        $requests = array_values(BotRequestStub::$handles);
        $upload = $requests[1];
        $body = $upload['options'][CURLOPT_POSTFIELDS];
        $this->assertIsString($body);
        $this->assertStringContainsString('name="data"; filename="bytes.bin"', $body);
        $this->assertStringContainsString('Content-Type: application/octet-stream', $body);
        $this->assertStringContainsString("binary\x00content", $body);
        $this->assertNotContains('Authorization: secret-token', $upload['options'][CURLOPT_HTTPHEADER]);
    }

    public function testResumableUploadRetriesOnlyFailedChunk(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json([
                'url' => 'https://upload.example.test/resumable',
                'token' => 'file-token',
            ]),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse(['raw' => '', 'status' => 200]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['code' => 'temporary', 'message' => 'retry this chunk']),
            'status' => 503,
        ]);
        BotRequestStub::queueResponse(['raw' => '', 'status' => 200]);
        BotRequestStub::queueResponse(['raw' => '', 'status' => 200]);
        $path = $this->temporaryFile('0123456789');
        $progress = [];
        $options = (new UploadOptions())
            ->withChunkSize(4)
            ->withInitialRetryDelay(0)
            ->withProgress(static function (UploadProgress $event) use (&$progress): void {
                $progress[] = $event;
            });

        $token = (new Bot('secret-token'))->uploadFileWithOptions(
            UploadType::FILE,
            $path,
            'sample.bin',
            'application/octet-stream',
            $options
        );

        $this->assertSame('file-token', $token);
        $requests = array_values(BotRequestStub::$handles);
        $this->assertCount(5, $requests);
        $chunks = array_slice($requests, 1);
        $this->assertSame(
            ['bytes 0-3/10', 'bytes 4-7/10', 'bytes 4-7/10', 'bytes 8-9/10'],
            array_map([$this, 'contentRange'], $chunks)
        );
        $this->assertSame('0123', $chunks[0]['options'][CURLOPT_POSTFIELDS]);
        $this->assertSame($chunks[1]['options'][CURLOPT_POSTFIELDS], $chunks[2]['options'][CURLOPT_POSTFIELDS]);
        $this->assertSame('89', $chunks[3]['options'][CURLOPT_POSTFIELDS]);
        foreach ($chunks as $chunk) {
            $headers = $chunk['options'][CURLOPT_HTTPHEADER];
            $this->assertContains('Content-Disposition: attachment; filename="sample.bin"', $headers);
            $this->assertContains('Content-Type: application/x-binary; charset=x-user-defined', $headers);
            $this->assertContains('X-File-Name: sample.bin', $headers);
            $this->assertContains('X-Uploading-Mode: parallel', $headers);
            $this->assertNotContains('Authorization: secret-token', $headers);
        }
        $this->assertSame([4, 8, 10], array_map(
            static fn(UploadProgress $event): int => $event->uploaded,
            $progress
        ));
    }

    public function testPreCancelledUploadStopsBeforeFirstChunk(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json([
                'url' => 'https://upload.example.test/resumable',
                'token' => 'file-token',
            ]),
            'status' => 200,
        ]);
        $path = $this->temporaryFile('content');
        $options = (new UploadOptions())->withCancellation(static fn(): bool => true);

        $this->expectException(CancelledException::class);
        try {
            (new Bot('secret-token'))->uploadFileWithOptions(
                UploadType::FILE,
                $path,
                'sample.bin',
                'application/octet-stream',
                $options
            );
        } finally {
            $this->assertCount(1, BotRequestStub::$handles);
        }
    }

    public function testCancellationAbortsActiveChunk(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json([
                'url' => 'https://upload.example.test/resumable',
                'token' => 'file-token',
            ]),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse(['raw' => '', 'status' => 200]);
        $path = $this->temporaryFile('content');
        $checks = 0;
        $options = (new UploadOptions())->withCancellation(static function () use (&$checks): bool {
            $checks++;

            return $checks >= 4;
        });

        $this->expectException(CancelledException::class);
        try {
            (new Bot('secret-token'))->uploadFileWithOptions(
                UploadType::FILE,
                $path,
                'sample.bin',
                'application/octet-stream',
                $options
            );
        } finally {
            $this->assertCount(2, BotRequestStub::$handles);
        }
    }

    public function testUploadOptionsRejectUnboundedChunksBeforeRequest(): void
    {
        $path = $this->temporaryFile('content');
        $options = (new UploadOptions())->withChunkSize(UploadOptions::MAX_CHUNK_SIZE + 1);

        $this->expectException(ValidationException::class);
        try {
            (new Bot('secret-token'))->uploadFileWithOptions(
                UploadType::FILE,
                $path,
                'sample.bin',
                'application/octet-stream',
                $options
            );
        } finally {
            $this->assertSame([], BotRequestStub::$handles);
        }
    }

    public function testFilenameRejectsResumableHeaderInjection(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json([
                'url' => 'https://upload.example.test/resumable',
                'token' => 'file-token',
            ]),
            'status' => 200,
        ]);
        $path = $this->temporaryFile('content');

        $this->expectException(ValidationException::class);
        (new Bot('secret-token'))->uploadFile(
            UploadType::FILE,
            $path,
            "sample.bin\r\nX-Foo: bar",
            'application/octet-stream'
        );
    }

    public function testNonRetryableChunkErrorIsStructuredAndNotRetried(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json([
                'url' => 'https://upload.example.test/resumable',
                'token' => 'file-token',
            ]),
            'status' => 200,
        ]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['code' => 'invalid.chunk', 'message' => 'bad chunk']),
            'status' => 400,
        ]);
        $path = $this->temporaryFile('content');

        try {
            (new Bot('secret-token'))->uploadFileWithOptions(
                UploadType::FILE,
                $path,
                'sample.bin',
                'application/octet-stream',
                (new UploadOptions())->withChunkSize(4)->withInitialRetryDelay(0)
            );
            $this->fail('Expected ApiException');
        } catch (ApiException $error) {
            $this->assertSame(400, $error->getStatus());
            $this->assertSame('invalid.chunk', $error->getMaxCode());
            $this->assertStringContainsString('bad chunk', $error->getMessage());
        }
        $this->assertCount(2, BotRequestStub::$handles);
    }

    /** Create one temporary upload file and remember it for cleanup. */
    private function temporaryFile(string $contents): string
    {
        $path = tempnam(sys_get_temp_dir(), 'maxoxide-upload-test-');
        $this->assertNotFalse($path);
        $written = file_put_contents($path, $contents);
        $this->assertSame(strlen($contents), $written);
        $this->temporaryFiles[] = $path;

        return $path;
    }

    /** Extract Content-Range from one recorded cURL request. */
    private function contentRange(array $request): string
    {
        foreach ($request['options'][CURLOPT_HTTPHEADER] as $header) {
            if (strpos($header, 'Content-Range: ') === 0) {
                return substr($header, strlen('Content-Range: '));
            }
        }

        $this->fail('No Content-Range header was recorded');
    }

    /** Encode a deterministic synthetic response body. */
    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $this->assertNotFalse($json);

        return $json;
    }
}
