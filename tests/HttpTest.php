<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use Maxoxide\ApiException;
use Maxoxide\Bot;
use Maxoxide\BotRequestStub;
use Maxoxide\ConfigurationException;
use Maxoxide\ProxyConfig;
use Maxoxide\RateLimitConfig;
use Maxoxide\RetryPolicy;
use PHPUnit\Framework\TestCase;

final class HttpTest extends TestCase
{
    protected function setUp(): void
    {
        BotRequestStub::reset();
    }

    public function testBuilderAppliesManagedOptionsAndRawExecuteDoesNotUnwrapMessage(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json(['message' => ['value' => 7]]),
            'status' => 200,
        ]);

        $bot = Bot::builder('secret-token')
            ->baseUrl('http://127.0.0.1:8080/gateway')
            ->requestTimeout(12)
            ->connectTimeout(3)
            ->uploadTimeout(90)
            ->noProxy()
            ->curlOptions([CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_1_1])
            ->rateLimits(RateLimitConfig::disabled())
            ->retryPolicy(RetryPolicy::disabled())
            ->build();

        $payload = $bot->execute('GET', '/raw', ['value' => 'a b']);

        $this->assertSame(['message' => ['value' => 7]], $payload);
        $this->assertSame('secret-token', $bot->token());
        $this->assertSame('http://127.0.0.1:8080/gateway/', $bot->baseUrl());
        $request = BotRequestStub::lastHandle();
        $this->assertSame('http://127.0.0.1:8080/gateway/raw?value=a%20b', $request['url']);
        $this->assertSame(12, $request['options'][CURLOPT_TIMEOUT]);
        $this->assertSame(3, $request['options'][CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame('', $request['options'][CURLOPT_PROXY]);
        $this->assertSame(CURL_HTTP_VERSION_1_1, $request['options'][CURLOPT_HTTP_VERSION]);
        $this->assertTrue($request['options'][CURLOPT_SSL_VERIFYPEER]);
        $this->assertSame(2, $request['options'][CURLOPT_SSL_VERIFYHOST]);
        $this->assertFileIsReadable($request['options'][CURLOPT_CAINFO]);
    }

    public function testExplicitProxyUsesSeparateCredentialsAndExclusions(): void
    {
        BotRequestStub::queueResponse(['raw' => $this->json(['ok' => true]), 'status' => 200]);
        $proxy = ProxyConfig::fromUrl('socks5h://proxy.example.test:1080')
            ->withBasicAuth('proxy-user', 'proxy-password')
            ->withNoProxyHosts(['localhost', '.internal.test']);

        $bot = Bot::builder('token')
            ->proxy($proxy)
            ->rateLimits(RateLimitConfig::disabled())
            ->retryPolicy(RetryPolicy::disabled())
            ->build();
        $bot->execute('GET', '/proxy');

        $options = BotRequestStub::lastHandle()['options'];
        $this->assertSame('socks5h://proxy.example.test:1080', $options[CURLOPT_PROXY]);
        if (defined('CURLOPT_PROXYUSERNAME')) {
            $this->assertSame('proxy-user', $options[CURLOPT_PROXYUSERNAME]);
            $this->assertSame('proxy-password', $options[CURLOPT_PROXYPASSWORD]);
        } else {
            $this->assertSame('proxy-user:proxy-password', $options[CURLOPT_PROXYUSERPWD]);
        }
        $this->assertSame('localhost,.internal.test', $options[CURLOPT_NOPROXY]);
    }

    public function testForbiddenCurlOptionPointsToDedicatedBuilderMethod(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('BotBuilder::requestTimeout()');

        Bot::builder('token')->curlOptions([CURLOPT_TIMEOUT => 1]);
    }

    public function testBuilderRejectsInsecureRemoteBaseUrl(): void
    {
        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('must use HTTPS');

        Bot::builder('token')->baseUrl('http://example.com')->build();
    }

    public function testGetRetriesRateLimitAndHonorsStructuredErrorFields(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json(['code' => 'rate.limit', 'message' => 'slow down']),
            'status' => 429,
            'headers' => ['Retry-After' => '0'],
        ]);
        BotRequestStub::queueResponse([
            'raw' => $this->json(['user_id' => 7, 'first_name' => 'Bot', 'is_bot' => true]),
            'status' => 200,
        ]);

        $bot = Bot::builder('token')
            ->rateLimits(RateLimitConfig::disabled())
            ->retryPolicy(new RetryPolicy(2, 0, 0))
            ->build();
        $bot->getMe();

        $this->assertCount(2, BotRequestStub::$handles);
    }

    public function testApiExceptionRetainsBoundedRawResponse(): void
    {
        $raw = $this->json([
            'code' => 'request.invalid',
            'message' => 'invalid request',
            'details' => str_repeat('я', 5000),
        ]);
        BotRequestStub::queueResponse([
            'raw' => $raw,
            'status' => 400,
            'headers' => ['Retry-After' => '15'],
        ]);

        $bot = Bot::builder('token')
            ->rateLimits(RateLimitConfig::disabled())
            ->retryPolicy(RetryPolicy::disabled())
            ->build();

        try {
            $bot->execute('GET', '/error');
            $this->fail('Expected ApiException');
        } catch (ApiException $error) {
            $this->assertSame(400, $error->getStatus());
            $this->assertSame('request.invalid', $error->getMaxCode());
            $this->assertSame(15, $error->getRetryAfterSeconds());
            $this->assertSame('invalid request', substr($error->getMessage(), -15));
            preg_match_all('/./us', (string) $error->getRawResponse(), $characters);
            $this->assertCount(4096, $characters[0]);
        }
    }

    public function testExecuteRejectsAbsoluteAndTraversingPaths(): void
    {
        $bot = new Bot('token');

        foreach (['https://example.com', '//example.com', '/../secret', '/%2e%2e/secret'] as $path) {
            try {
                $bot->execute('GET', $path);
                $this->fail("Expected path rejection for {$path}");
            } catch (ConfigurationException $error) {
                $this->assertNotSame('', $error->getMessage());
            }
        }
    }

    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertNotFalse($json);

        return $json;
    }
}
