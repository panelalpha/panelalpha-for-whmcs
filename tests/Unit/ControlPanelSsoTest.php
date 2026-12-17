<?php

namespace Tests\Unit;

use Mockery;
use PHPUnit\Framework\TestCase;
use WHMCS\Module\Server\PanelAlpha\Apis\PanelAlphaApi;
use WHMCS\Module\Server\PanelAlpha\Apis\PanelAlphaApi\Request;
use WHMCS\Module\Server\PanelAlpha\Curl;
use WHMCS\Module\Server\PanelAlpha\Helper;

/**
 * Control panel login: admin route, 404 fallback for 1.x panels, button filter, account check.
 */
class ControlPanelSsoTest extends TestCase
{
    /** @var array<int, array{method: string, url: string, headers: array}> */
    private array $sent = [];

    /** @var array<int, array{0: int, 1: string}> Queued [status, body] answers. */
    private array $answers = [];

    private int $lastStatus = 200;

    private string $lastBody = '';

    protected function tearDown(): void
    {
        Mockery::close();
    }

    private function makeApi(array $answers): PanelAlphaApi
    {
        $this->sent = [];
        $this->answers = $answers;

        $curl = Mockery::mock(Curl::class);
        $curl->shouldReceive('verifySsl');
        $curl->shouldReceive('call')->andReturnUsing(function ($method, $url, $body, $options) {
            $this->sent[] = [
                'method' => $method,
                'url' => $url,
                'headers' => $options[CURLOPT_HTTPHEADER] ?? [],
            ];
            [$this->lastStatus, $this->lastBody] = array_shift($this->answers);

            return $this->lastBody;
        });
        $curl->shouldReceive('getLastHttpCode')->andReturnUsing(fn () => $this->lastStatus);
        $curl->shouldReceive('getLastCall')->andReturnUsing(fn () => [
            'requestHeaders' => '',
            'request' => '',
            'responseHeaders' => '',
            'response' => $this->lastBody,
        ]);

        $api = new PanelAlphaApi(['serverhostname' => 'panel.example', 'serveraccesshash' => 'token']);
        $request = new Request(['serverhostname' => 'panel.example', 'serveraccesshash' => 'token']);
        $request->curl = $curl;

        $property = new \ReflectionProperty(PanelAlphaApi::class, 'request');
        $property->setAccessible(true);
        $property->setValue($api, $request);

        return $api;
    }

    private function hasUserHeader(array $call): bool
    {
        foreach ($call['headers'] as $header) {
            if (stripos($header, 'X-PanelAlpha-User:') === 0) {
                return true;
            }
        }

        return false;
    }

    public function testAdminRouteIsCalledWithoutUserHeader(): void
    {
        $api = $this->makeApi([[200, '{"data":{"url":"https://cp.example/login"}}']]);

        $result = $api->getControlPanelSsoUrl(7, 42);

        $this->assertSame('https://cp.example/login', $result['url']);
        $this->assertCount(1, $this->sent);
        $this->assertSame('POST', $this->sent[0]['method']);
        $this->assertStringEndsWith('/api/admin/server-accounts/7/control-panel-sso-url', $this->sent[0]['url']);
        $this->assertFalse($this->hasUserHeader($this->sent[0]));
    }

    public function testNotFoundFallsBackToUserRouteWithHeader(): void
    {
        $api = $this->makeApi([
            [404, '{"message":"Not Found"}'],
            [200, '{"data":{"url":"https://cp.example/old"}}'],
        ]);

        $result = $api->getControlPanelSsoUrl(7, 42);

        $this->assertSame('https://cp.example/old', $result['url']);
        $this->assertCount(2, $this->sent);
        $this->assertStringEndsWith('/api/server-accounts/7/control-panel-sso-url', $this->sent[1]['url']);
        $this->assertStringNotContainsString('/api/admin/', $this->sent[1]['url']);
        $this->assertContains('X-PanelAlpha-User: 42', $this->sent[1]['headers']);
    }

    public function testUnprocessableDoesNotFallBack(): void
    {
        $api = $this->makeApi([[422, '{"message":"Control panel login is not available."}']]);

        try {
            $api->getControlPanelSsoUrl(7, 42);
            $this->fail('Expected an exception.');
        } catch (\Exception $e) {
            $this->assertSame('Control panel login is not available.', $e->getMessage());
            $this->assertSame(422, $e->getCode());
        }

        $this->assertCount(1, $this->sent);
    }

    public function testNotFoundThenUnauthenticatedShowsTheFirstError(): void
    {
        // The admin route answers 404 (no such account), the user route answers 401 for an admin token.
        $api = $this->makeApi([
            [404, '{"message":"No query results"}'],
            [401, '{"message":"Unauthenticated."}'],
        ]);

        try {
            $api->getControlPanelSsoUrl(7, 42);
            $this->fail('Expected an exception.');
        } catch (\Exception $e) {
            $this->assertSame('No query results', $e->getMessage());
            $this->assertSame(404, $e->getCode());
        }

        $this->assertCount(2, $this->sent);
    }

    public function testFallbackErrorOtherThanUnauthenticatedIsShown(): void
    {
        $api = $this->makeApi([
            [404, '{"message":"Not Found"}'],
            [422, '{"message":"Control panel login is not available."}'],
        ]);

        try {
            $api->getControlPanelSsoUrl(7, 42);
            $this->fail('Expected an exception.');
        } catch (\Exception $e) {
            $this->assertSame('Control panel login is not available.', $e->getMessage());
            $this->assertSame(422, $e->getCode());
        }
    }

    /**
     * @dataProvider webUrlProvider
     */
    public function testOnlyWebAddressesAreOpened($url, bool $expected): void
    {
        $this->assertSame($expected, Helper::isWebUrl($url));
    }

    public static function webUrlProvider(): array
    {
        return [
            'https' => ['https://cp.example:2083/cpsess1/login/?session=a', true],
            'http' => ['http://cp.example/login', true],
            'upper case scheme' => ['HTTPS://cp.example/login', true],
            'javascript' => ['javascript:alert(1)', false],
            'data' => ['data:text/html,x', false],
            'ftp' => ['ftp://cp.example/', false],
            'no scheme' => ['//cp.example/login', false],
            'empty' => ['', false],
            'null' => [null, false],
            'array' => [['https://cp.example'], false],
        ];
    }

    public function testNotFoundWithoutUserIdIsRethrown(): void
    {
        $api = $this->makeApi([[404, '{"message":"Not Found"}']]);

        try {
            $api->getControlPanelSsoUrl(7, null);
            $this->fail('Expected an exception.');
        } catch (\Exception $e) {
            $this->assertSame('Not Found', $e->getMessage());
            $this->assertSame(404, $e->getCode());
        }

        $this->assertCount(1, $this->sent);
    }

    /**
     * @dataProvider errorCodeProvider
     */
    public function testExceptionCodeEqualsHttpStatus(int $status, string $body, string $message): void
    {
        $api = $this->makeApi([[$status, $body]]);

        try {
            $api->getControlPanelSsoUrl(7, null);
            $this->fail('Expected an exception.');
        } catch (\Exception $e) {
            $this->assertSame($message, $e->getMessage());
            $this->assertSame($status, $e->getCode());
        }
    }

    public static function errorCodeProvider(): array
    {
        return [
            '401' => [401, '{"message":"Unauthenticated."}', 'Unauthenticated'],
            '422' => [422, '{"message":"Invalid."}', 'Invalid.'],
            '502' => [502, '<html>Bad Gateway</html>', 'Request failed (HTTP 502)'],
        ];
    }

    public function testFilterKeepsOnlyControlPanelAccounts(): void
    {
        $accounts = [
            ['id' => 1, 'type' => 'cpanel'],
            ['id' => 2, 'type' => 'panelalpha'],
            ['id' => 3, 'type' => 'directadmin'],
            ['id' => 4, 'type' => 'wp-cloud'],
            ['id' => 5, 'type' => 'plesk'],
            ['id' => 6],
        ];

        $filtered = Helper::filterControlPanelAccounts($accounts);

        $this->assertSame([1, 3, 5], array_column($filtered, 'id'));
        $this->assertSame([], Helper::filterControlPanelAccounts([['id' => 2, 'type' => 'panelalpha']]));
    }

    public function testForeignAccountIsRefused(): void
    {
        $accounts = [['id' => 10, 'type' => 'cpanel'], ['id' => 11, 'type' => 'plesk']];

        $this->assertTrue(Helper::serviceHasServerAccount($accounts, 11));
        $this->assertFalse(Helper::serviceHasServerAccount($accounts, 12));
        $this->assertFalse(Helper::serviceHasServerAccount([], 10));
    }
}
