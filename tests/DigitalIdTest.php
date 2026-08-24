<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use Maxoxide\ApiException;
use Maxoxide\BotRequestStub;
use Maxoxide\ConfigurationException;
use Maxoxide\DigitalIdClient;
use Maxoxide\InvalidResponseException;
use Maxoxide\ProxyConfig;
use PHPUnit\Framework\TestCase;

final class DigitalIdTest extends TestCase
{
    protected function setUp(): void
    {
        BotRequestStub::reset();
    }

    public function testUsesSeparatePartnerTokenAndCallerOwnedPayload(): void
    {
        BotRequestStub::queueResponse([
            'raw' => $this->json(['verified' => true]),
            'status' => 200,
        ]);
        $client = (new DigitalIdClient('digital-id-token'))
            ->endpoint('https://digital.example.test/v2/business/pos/age-verification')
            ->timeout(12)
            ->connectTimeout(3)
            ->proxy(ProxyConfig::fromUrl('http://proxy.example.test:8080'));

        $response = $client->verifyAgeRaw(['partner_payload' => 'opaque']);

        $this->assertSame(['verified' => true], $response);
        $request = BotRequestStub::lastHandle();
        $this->assertSame(
            'https://digital.example.test/v2/business/pos/age-verification',
            $request['url']
        );
        $this->assertSame('POST', $request['options'][CURLOPT_CUSTOMREQUEST]);
        $this->assertSame(12, $request['options'][CURLOPT_TIMEOUT]);
        $this->assertSame(3, $request['options'][CURLOPT_CONNECTTIMEOUT]);
        $this->assertSame('http://proxy.example.test:8080', $request['options'][CURLOPT_PROXY]);
        $this->assertContains('Authorization: digital-id-token', $request['options'][CURLOPT_HTTPHEADER]);
        $this->assertJsonStringEqualsJsonString(
            $this->json(['partner_payload' => 'opaque']),
            $request['options'][CURLOPT_POSTFIELDS]
        );
    }

    public function testUsesProductionEndpointAndThirtySecondTimeoutByDefault(): void
    {
        BotRequestStub::queueResponse(['raw' => $this->json(['verified' => false]), 'status' => 200]);
        $client = new DigitalIdClient('partner-token');

        $client->verifyAge(['payload' => 'value']);

        $request = BotRequestStub::lastHandle();
        $this->assertSame(DigitalIdClient::AGE_VERIFICATION_ENDPOINT, $request['url']);
        $this->assertSame(30, $request['options'][CURLOPT_TIMEOUT]);
        $this->assertContains('Authorization: partner-token', $request['options'][CURLOPT_HTTPHEADER]);
    }

    public function testNonSuccessResponseUsesStructuredApiException(): void
    {
        $raw = $this->json(['code' => 'verification.denied', 'message' => 'request denied']);
        BotRequestStub::queueResponse(['raw' => $raw, 'status' => 422]);

        try {
            (new DigitalIdClient('partner-token'))->verifyAgeRaw(['payload' => 'value']);
            $this->fail('Expected ApiException');
        } catch (ApiException $error) {
            $this->assertSame(422, $error->getStatus());
            $this->assertSame('verification.denied', $error->getMaxCode());
            $this->assertSame($raw, $error->getRawResponse());
            $this->assertStringContainsString('request denied', $error->getMessage());
        }
    }

    public function testRejectsInvalidSuccessJson(): void
    {
        BotRequestStub::queueResponse(['raw' => 'not json', 'status' => 200]);

        $this->expectException(InvalidResponseException::class);
        (new DigitalIdClient('partner-token'))->verifyAgeRaw(['payload' => 'value']);
    }

    public function testEndpointPolicyAllowsOnlyHttpsOrLoopbackHttp(): void
    {
        $client = new DigitalIdClient('partner-token');
        $this->assertSame(DigitalIdClient::AGE_VERIFICATION_ENDPOINT, $client->getEndpoint());
        $this->assertSame(
            $client,
            $client->endpoint('http://127.0.0.1:8080/v2/business/pos/age-verification')
        );

        $this->expectException(ConfigurationException::class);
        $client->endpoint('http://example.com/v2/business/pos/age-verification');
    }

    public function testRejectsEmptyOrHeaderUnsafeToken(): void
    {
        foreach (['', "token\r\nX-Foo: value"] as $token) {
            try {
                new DigitalIdClient($token);
                $this->fail('Expected invalid Digital ID token');
            } catch (ConfigurationException $error) {
                $this->assertStringContainsString('token', strtolower($error->getMessage()));
            }
        }
    }

    /** Encode a deterministic synthetic response body. */
    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertNotFalse($json);

        return $json;
    }
}
