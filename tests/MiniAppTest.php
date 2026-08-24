<?php

declare(strict_types=1);

namespace Maxoxide\Tests;

use Maxoxide\MiniAppContact;
use Maxoxide\MiniAppValidationException;
use Maxoxide\MiniAppValidator;
use PHPUnit\Framework\TestCase;

final class MiniAppTest extends TestCase
{
    public function testValidatesSignedFreshInitializationData(): void
    {
        $user = $this->json([
            'id' => 7,
            'first_name' => 'Max',
            'last_name' => null,
            'username' => 'max',
            'language_code' => 'ru',
            'photo_url' => null,
        ]);
        $chat = $this->json(['id' => 42, 'type' => 'chat']);
        $input = $this->signedData('token', [
            'query_id' => 'q1',
            'ip' => '192.0.2.1',
            'auth_date' => '1000',
            'user' => $user,
            'chat' => $chat,
            'start_param' => 'catalog',
            'future_field' => 'preserved',
        ]);

        $data = (new MiniAppValidator('token'))->validateAt($input, 1100);

        $this->assertSame(1000, $data->authDate);
        $this->assertSame('q1', $data->queryId);
        $this->assertSame('192.0.2.1', $data->ip);
        $this->assertSame('catalog', $data->startParam);
        $this->assertSame(7, $data->user->id);
        $this->assertSame('Max', $data->user->firstName);
        $this->assertSame('ru', $data->user->languageCode);
        $this->assertSame(42, $data->chat->id);
        $this->assertSame('chat', $data->chat->type);
        $this->assertSame('preserved', $data->fields['future_field']);
        $this->assertArrayNotHasKey('hash', $data->fields);
    }

    public function testRejectsDuplicateDecodedParameter(): void
    {
        $input = $this->signedData('token', ['auth_date' => '1000']);

        try {
            (new MiniAppValidator('token'))->validateAt($input . '&auth%5Fdate=1000', 1000);
            $this->fail('Expected duplicate parameter rejection');
        } catch (MiniAppValidationException $error) {
            $this->assertSame('duplicate_parameter', $error->getReason());
            $this->assertSame('auth_date', $error->getField());
        }
    }

    public function testRejectsTamperingExpirationAndFutureTimestamp(): void
    {
        $validator = new MiniAppValidator('token');
        $valid = $this->signedData('token', ['auth_date' => '1000', 'query_id' => 'q1']);

        $this->assertMiniAppReason('invalid_signature', static function () use ($validator, $valid): void {
            $validator->validateAt(str_replace('q1', 'q2', $valid), 1100);
        });
        $this->assertMiniAppReason('expired', function () use ($validator): void {
            $validator->validateAt($this->signedData('token', ['auth_date' => '1000']), 5000);
        });
        $this->assertMiniAppReason('future_auth_date', function () use ($validator): void {
            $validator->validateAt($this->signedData('token', ['auth_date' => '1040']), 1000);
        });
    }

    public function testRequiresWellFormedHashAndAuthenticationDate(): void
    {
        $validator = new MiniAppValidator('token');

        $this->assertMiniAppReason('invalid_parameter', static function () use ($validator): void {
            $validator->validateAt('auth_date=1000&hash=abc', 1000);
        });
        $this->assertMiniAppReason('missing_parameter', function () use ($validator): void {
            $validator->validateAt($this->signedData('token', ['query_id' => 'q1']), 1000);
        });
    }

    public function testParsesOptionalJsonOnlyAfterSignatureValidation(): void
    {
        $validator = new MiniAppValidator('token');
        $invalidUser = $this->signedData('token', ['auth_date' => '1000', 'user' => '[]']);

        try {
            $validator->validateAt($invalidUser, 1000);
            $this->fail('Expected invalid user JSON type');
        } catch (MiniAppValidationException $error) {
            $this->assertSame('invalid_parameter', $error->getReason());
            $this->assertSame('user', $error->getField());
        }

        $tampered = str_replace(rawurlencode('[]'), rawurlencode('not-json'), $invalidUser);
        $this->assertMiniAppReason('invalid_signature', static function () use ($validator, $tampered): void {
            $validator->validateAt($tampered, 1000);
        });
    }

    public function testValidatesContactAndNormalizesOnePlusPrefix(): void
    {
        $signed = "auth_date=1000\nphone=79991234567\nuser_id=7";
        $hash = hash_hmac('sha256', $signed, 'token');
        $validator = new MiniAppValidator('token');

        $this->assertTrue($validator->validateContact(
            new MiniAppContact('+79991234567', '1000', $hash),
            7
        ));
        $this->assertFalse($validator->validateContact(
            new MiniAppContact('+79991234567', '1000', str_repeat('0', 64)),
            7
        ));
        $this->assertFalse($validator->validateContact(
            new MiniAppContact('+79991234567', '1000', 'not-hex'),
            7
        ));
    }

    public function testCustomFreshnessWindowsAreEnforced(): void
    {
        $validator = (new MiniAppValidator('token'))->maxAge(10)->futureTolerance(5);

        $this->assertMiniAppReason('expired', function () use ($validator): void {
            $validator->validateAt($this->signedData('token', ['auth_date' => '989']), 1000);
        });
        $this->assertMiniAppReason('future_auth_date', function () use ($validator): void {
            $validator->validateAt($this->signedData('token', ['auth_date' => '1006']), 1000);
        });
    }

    public function testRejectsEmptyTokenAndInitializationData(): void
    {
        $this->assertMiniAppReason('empty_token', static function (): void {
            new MiniAppValidator('');
        });
        $this->assertMiniAppReason('empty_data', static function (): void {
            (new MiniAppValidator('token'))->validateAt('', 1000);
        });
    }

    /** Sign decoded fields with the current MAX Mini App HMAC algorithm. */
    private function signedData(string $token, array $fields): string
    {
        ksort($fields, SORT_STRING);
        $lines = [];
        foreach ($fields as $key => $value) {
            $lines[] = "{$key}={$value}";
        }
        $secret = hash_hmac('sha256', $token, 'WebAppData', true);
        $fields['hash'] = hash_hmac('sha256', implode("\n", $lines), $secret);

        return http_build_query($fields, '', '&', PHP_QUERY_RFC3986);
    }

    /** Assert one stable Mini App rejection category. */
    private function assertMiniAppReason(string $reason, callable $operation): void
    {
        try {
            $operation();
            $this->fail("Expected Mini App validation reason {$reason}");
        } catch (MiniAppValidationException $error) {
            $this->assertSame($reason, $error->getReason());
        }
    }

    /** Encode one deterministic nested JSON field. */
    private function json(array $payload): string
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $this->assertNotFalse($json);

        return $json;
    }
}
