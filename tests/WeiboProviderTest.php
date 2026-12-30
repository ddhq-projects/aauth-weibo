<?php

declare(strict_types=1);

namespace AAuthWeibo\Tests;

use AAuth\Config\Config;
use AAuth\Social\FlowStorage;
use AAuth\Social\FlowStore;
use AAuth\Social\Http\HttpException;
use AAuth\Social\Http\HttpResponse;
use AAuth\Social\SocialAuthException;
use AAuthWeibo\Providers\WeiboProvider;
use PHPUnit\Framework\TestCase;

final class WeiboProviderTest extends TestCase
{
    protected function setUp(): void
    {
        $GLOBALS['wpdb'] = new \AAuth\Tests\Social\FakeSocialWpdb();
        putenv('AAUTH_WEIBO_ENABLED=1');
        putenv('AAUTH_WEIBO_CLIENT_ID=weibo-client');
        putenv('AAUTH_WEIBO_CLIENT_SECRET=weibo-secret');
        putenv('AAUTH_WEIBO_SCOPE');
    }

    protected function tearDown(): void
    {
        foreach ([
            'AAUTH_WEIBO_ENABLED',
            'AAUTH_WEIBO_CLIENT_ID',
            'AAUTH_WEIBO_CLIENT_SECRET',
            'AAUTH_WEIBO_SCOPE',
        ] as $key) {
            putenv($key);
        }
    }

    public function testReadyRequiresEnabledClientIdAndSecret(): void
    {
        $provider = new WeiboProvider(new Config(), new FakeHttpClient([]));

        self::assertTrue($provider->isReady());
        self::assertSame('weibo', $provider->id());
        self::assertSame('Weibo', $provider->label());
        self::assertSame(['GET'], $provider->callbackMethods());
        self::assertSame('weibo:' . substr(hash('sha256', 'weibo-client'), 0, 16), $provider->issuer());

        putenv('AAUTH_WEIBO_CLIENT_SECRET');
        self::assertFalse((new WeiboProvider(new Config(), new FakeHttpClient([])))->isReady());
    }

    public function testAuthorizationUrlOmitsScopeByDefaultAndAddsConfiguredScope(): void
    {
        $provider = new WeiboProvider(new Config(), new FakeHttpClient([]));
        [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/wp-json/aauth/v1/weibo/callback');
        $url = $provider->authorizationUrl($flow, 'https://example.test/wp-json/aauth/v1/weibo/callback', $storage);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        self::assertStringStartsWith('https://api.weibo.com/oauth2/authorize?', $url);
        self::assertSame('code', $query['response_type']);
        self::assertSame('weibo-client', $query['client_id']);
        self::assertSame('https://example.test/wp-json/aauth/v1/weibo/callback', $query['redirect_uri']);
        self::assertSame($flow['state_value'], $query['state']);
        self::assertArrayNotHasKey('scope', $query);

        putenv('AAUTH_WEIBO_SCOPE=email');
        $provider = new WeiboProvider(new Config(), new FakeHttpClient([]));
        $url = $provider->authorizationUrl($flow, 'https://example.test/wp-json/aauth/v1/weibo/callback', $storage);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame('email', $query['scope']);
    }

    public function testExchangeNormalizesProfileAndKeepsEmailUnverified(): void
    {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], (string) json_encode([
                'access_token' => 'weibo-token',
                'expires_in' => 3600,
                'uid' => 1234567890,
            ])),
            new HttpResponse(200, [], (string) json_encode([
                'idstr' => '1234567890123456789',
                'id' => 1234567890123456789,
                'screen_name' => '微博用户',
                'name' => 'Fallback Name',
                'avatar_hd' => 'https://img.example/hd.jpg',
                'avatar_large' => 'https://img.example/large.jpg',
                'profile_image_url' => 'https://img.example/thumb.jpg',
                'email' => 'weibo@example.test',
            ])),
        ]);
        $provider = new WeiboProvider(new Config(), $http);
        [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/wp-json/aauth/v1/weibo/callback');

        $profile = $provider->exchange(['code' => 'auth-code', 'state' => $flow['state_value']], $flow, $storage);

        self::assertCount(2, $http->requests);
        self::assertSame('POST', $http->requests[0]->method);
        self::assertSame('https://api.weibo.com/oauth2/access_token', $http->requests[0]->url);
        self::assertSame('authorization_code', $http->requests[0]->body['grant_type'] ?? null);
        self::assertSame('auth-code', $http->requests[0]->body['code'] ?? null);
        self::assertSame('https://example.test/wp-json/aauth/v1/weibo/callback', $http->requests[0]->body['redirect_uri'] ?? null);
        self::assertSame('weibo-client', $http->requests[0]->body['client_id'] ?? null);
        self::assertSame('weibo-secret', $http->requests[0]->body['client_secret'] ?? null);

        self::assertSame('GET', $http->requests[1]->method);
        self::assertSame('https://api.weibo.com/2/users/show.json', $http->requests[1]->url);
        self::assertSame('weibo-token', $http->requests[1]->query['access_token'] ?? null);
        self::assertSame('1234567890', $http->requests[1]->query['uid'] ?? null);
        self::assertIsString($http->requests[1]->query['uid']);

        self::assertSame('weibo', $profile->provider);
        self::assertSame('weibo:' . substr(hash('sha256', 'weibo-client'), 0, 16), $profile->issuer);
        self::assertSame('1234567890123456789', $profile->subject);
        self::assertIsString($profile->subject);
        self::assertSame('微博用户', $profile->displayName);
        self::assertSame('https://img.example/hd.jpg', $profile->avatarUrl);
        self::assertSame('weibo@example.test', $profile->email);
        self::assertFalse($profile->emailVerified);
    }

    public function testUidFallbackAndProfileFallbacks(): void
    {
        $http = new FakeHttpClient([
            new HttpResponse(200, [], '{"access_token":"weibo-token","expires_in":3600}'),
            new HttpResponse(200, [], '{"uid":987654321}'),
            new HttpResponse(200, [], (string) json_encode([
                'id' => 556677,
                'name' => 'Display Fallback',
                'avatar_large' => 'https://img.example/large.jpg',
                'profile_image_url' => 'https://img.example/thumb.jpg',
            ])),
        ]);
        $provider = new WeiboProvider(new Config(), $http);
        [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/wp-json/aauth/v1/weibo/callback');

        $profile = $provider->exchange(['code' => 'auth-code', 'state' => $flow['state_value']], $flow, $storage);

        self::assertCount(3, $http->requests);
        self::assertSame('https://api.weibo.com/2/account/get_uid.json', $http->requests[1]->url);
        self::assertSame('weibo-token', $http->requests[1]->query['access_token'] ?? null);
        self::assertSame('https://api.weibo.com/2/users/show.json', $http->requests[2]->url);
        self::assertSame('987654321', $http->requests[2]->query['uid'] ?? null);
        self::assertSame('556677', $profile->subject);
        self::assertIsString($profile->subject);
        self::assertSame('Display Fallback', $profile->displayName);
        self::assertSame('https://img.example/large.jpg', $profile->avatarUrl);
        self::assertNull($profile->email);
        self::assertFalse($profile->emailVerified);
    }

    public function testProfileSubjectFallsBackToTokenUidAndAvatarPriority(): void
    {
        $cases = [
            [['avatar_hd' => 'https://img/hd.jpg', 'avatar_large' => 'https://img/large.jpg', 'profile_image_url' => 'https://img/thumb.jpg'], 'https://img/hd.jpg'],
            [['avatar_large' => 'https://img/large.jpg', 'profile_image_url' => 'https://img/thumb.jpg'], 'https://img/large.jpg'],
            [['profile_image_url' => 'https://img/thumb.jpg'], 'https://img/thumb.jpg'],
            [[], null],
        ];

        foreach ($cases as [$fields, $expectedAvatar]) {
            $http = new FakeHttpClient([
                new HttpResponse(200, [], '{"access_token":"weibo-token","uid":"777"}'),
                new HttpResponse(200, [], (string) json_encode(array_merge([
                    'screen_name' => 'Only Screen',
                ], $fields))),
            ]);
            $provider = new WeiboProvider(new Config(), $http);
            [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/wp-json/aauth/v1/weibo/callback');

            $profile = $provider->exchange(['code' => 'auth-code', 'state' => $flow['state_value']], $flow, $storage);

            self::assertSame('777', $profile->subject);
            self::assertIsString($profile->subject);
            self::assertSame('Only Screen', $profile->displayName);
            self::assertSame($expectedAvatar, $profile->avatarUrl);
            self::assertNull($profile->email);
            self::assertFalse($profile->emailVerified);
        }
    }

    public function testCallbackErrorsStateMismatchAndMissingCode(): void
    {
        $provider = new WeiboProvider(new Config(), new FakeHttpClient([]));
        [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/callback');

        try {
            $provider->exchange(['error' => 'access_denied'], $flow, $storage);
            self::fail('Expected cancellation exception.');
        } catch (SocialAuthException $exception) {
            self::assertSame('aauth_social_cancelled', $exception->errorCode);
        }

        try {
            $provider->exchange(['error' => 'server_error'], $flow, $storage);
            self::fail('Expected provider error.');
        } catch (SocialAuthException $exception) {
            self::assertSame('aauth_social_provider_error', $exception->errorCode);
        }

        $badFlow = $flow;
        $badFlow['state_value'] = 'tampered';

        try {
            $provider->exchange(['code' => 'auth-code'], $badFlow, $storage);
            self::fail('Expected invalid state.');
        } catch (SocialAuthException $exception) {
            self::assertSame('aauth_social_invalid_state', $exception->errorCode);
        }

        try {
            $provider->exchange(['state' => $flow['state_value']], $flow, $storage);
            self::fail('Expected missing code.');
        } catch (SocialAuthException $exception) {
            self::assertSame('aauth_social_missing_code', $exception->errorCode);
        }
    }

    public function testTokenFailuresAndMalformedResponsesAreReported(): void
    {
        $cases = [
            new HttpException('network down'),
            new HttpResponse(401, [], '{"error":"invalid_client"}'),
            new HttpResponse(403, [], '{"error":"forbidden"}'),
            new HttpResponse(429, [], '{"error":"rate_limited"}'),
            new HttpResponse(500, [], 'server error'),
            new HttpResponse(503, [], 'unavailable'),
            new HttpResponse(200, [], '{"access_token":'),
            new HttpResponse(200, [], 'not-json'),
            new HttpResponse(200, [], '[]'),
            new HttpResponse(200, [], '{"error":"invalid_grant","error_code":21325}'),
            new HttpResponse(200, [], '{"access_token":"","uid":"1"}'),
        ];

        foreach ($cases as $case) {
            $provider = new WeiboProvider(new Config(), new FakeHttpClient([$case]));
            [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/callback');

            try {
                $provider->exchange(['code' => 'auth-code', 'state' => $flow['state_value']], $flow, $storage);
                self::fail('Expected SocialAuthException for failed token response.');
            } catch (SocialAuthException $exception) {
                self::assertSame('aauth_social_provider_error', $exception->errorCode);
            }
        }
    }

    public function testProfileAndUidFailuresAreReported(): void
    {
        $profileFailures = [
            new HttpException('network down'),
            new HttpResponse(401, [], 'unauthorized'),
            new HttpResponse(403, [], 'forbidden'),
            new HttpResponse(429, [], 'rate limited'),
            new HttpResponse(500, [], 'server error'),
            new HttpResponse(200, [], '{"id":'),
            new HttpResponse(200, [], '[]'),
            new HttpResponse(200, [], '{"error_code":10023,"error":"access token invalid"}'),
            new HttpResponse(200, [], '{"error":"bad request"}'),
        ];

        foreach ($profileFailures as $failure) {
            $provider = new WeiboProvider(new Config(), new FakeHttpClient([
                new HttpResponse(200, [], '{"access_token":"weibo-token","uid":"1"}'),
                $failure,
            ]));
            [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/callback');

            try {
                $provider->exchange(['code' => 'auth-code', 'state' => $flow['state_value']], $flow, $storage);
                self::fail('Expected SocialAuthException for failed profile response.');
            } catch (SocialAuthException $exception) {
                self::assertSame('aauth_social_provider_error', $exception->errorCode);
            }
        }

        $uidCases = [
            [new HttpResponse(200, [], '{"error_code":21332,"error":"invalid token"}'), 'aauth_social_provider_error'],
            [new HttpResponse(500, [], 'server error'), 'aauth_social_provider_error'],
            [new HttpResponse(200, [], '{}'), 'aauth_social_missing_subject'],
        ];

        foreach ($uidCases as [$failure, $expectedCode]) {
            $provider = new WeiboProvider(new Config(), new FakeHttpClient([
                new HttpResponse(200, [], '{"access_token":"weibo-token"}'),
                $failure,
            ]));
            [$flow, $storage] = $this->createFlowWithStorage('login', 'https://example.test/callback');

            try {
                $provider->exchange(['code' => 'auth-code', 'state' => $flow['state_value']], $flow, $storage);
                self::fail('Expected SocialAuthException for failed uid fallback.');
            } catch (SocialAuthException $exception) {
                self::assertSame($expectedCode, $exception->errorCode);
            }
        }
    }

    /**
     * @return array{0: array<string, mixed>, 1: FlowStorage}
     */
    private function createFlowWithStorage(string $intent = 'login', string $callbackUrl = 'https://example.test/wp-json/aauth/v1/weibo/callback'): array
    {
        $flows = new FlowStore();
        $created = $flows->create(['provider' => 'weibo', 'intent' => $intent, 'delivery' => 'wp_cookie', 'redirect_to' => '']);
        $flow = $flows->findOpenByState($created['state']) ?? [];
        $storage = new FlowStorage($flows, (string) $flow['flow_id'], $flow['storage']);
        $flow['state'] = $created['state'];
        $flow['state_value'] = $created['state'];
        $flow['callback_url'] = $callbackUrl;

        return [$flow, $storage];
    }
}
