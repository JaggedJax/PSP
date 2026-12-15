<?php

namespace PSP\Tests\Http;

use PSP\Http\Http;
use PHPUnit\Framework\TestCase;

class HttpTest extends TestCase
{
	/**
	 * Read the private oauth_refresh_params property - there's no public getter, and adding one
	 * solely for this test isn't worth it when reflection does the job
	 * @param Http $http
	 * @return array
	 */
	private function oauth_refresh_params(Http $http): array
	{
		$property = new \ReflectionProperty(Http::class, 'oauth_refresh_params');

		return $property->getValue($http);
	}

	public function testOauthRefreshSetupBuildsTheStartingHeaderImmediately(): void
	{
		$calls = 0;
		$header_builder = function () use (&$calls) {
			$calls++;
			return 'Authorization: Bearer initial-token';
		};

		$http = new Http('https://example.com');
		$http->oauth_refresh_setup([401], fn () => null, [], $header_builder);

		$params = $this->oauth_refresh_params($http);

		$this->assertSame(1, $calls, 'The header-building callable must be invoked once by oauth_refresh_setup() itself');
		$this->assertSame('Authorization: Bearer initial-token', $params['oauth_header']);
	}

	public function testOauthRefreshSetupStoresTheRefreshHttpStatusAsAnArray(): void
	{
		$http = new Http('https://example.com');
		$http->oauth_refresh_setup([401], fn () => null, [], fn () => 'Authorization: Bearer x');

		$params = $this->oauth_refresh_params($http);

		$this->assertSame([401], $params['refresh_http_status']);
	}

	public function testOauthRefreshSetupAcceptsMultipleRefreshHttpStatuses(): void
	{
		$http = new Http('https://example.com');
		$http->oauth_refresh_setup([401, 403], fn () => null, [], fn () => 'Authorization: Bearer x');

		$params = $this->oauth_refresh_params($http);

		$this->assertSame([401, 403], $params['refresh_http_status']);
	}

	public function testStripHeadersHidesAuthorizationByDefault(): void
	{
		$headers = Http::strip_headers([
			'Authorization: Bearer abc',
			'authorization: Basic xyz',
			'Cookie: session=1',
			'X-Api-Key: secret',
			'Content-Type: application/json',
		], ['x-API-key']);

		$this->assertSame([
			'Authorization: **REMOVED**',
			'authorization: **REMOVED**',
			'Cookie: **REMOVED**',
			'X-Api-Key: **REMOVED**',
			'Content-Type: application/json',
		], $headers);
	}


	/**
	 * @return array<string, array{string, bool}>
	 */
	public static function localIpProvider(): array
	{
		return [
			'loopback' => ['127.0.0.1', true],
			'loopback range' => ['127.5.5.5', true],
			'10/8' => ['10.1.2.3', true],
			'172.16/12' => ['172.20.0.1', true],
			'192.168/16' => ['192.168.1.1', true],
			'metadata' => ['169.254.169.254', true],
			'cgnat' => ['100.64.0.1', true],
			'unspecified' => ['0.0.0.0', true],
			'ipv6 loopback' => ['::1', true],
			'ipv6 unspecified' => ['::', true],
			'ipv6 ula' => ['fd00::1', true],
			'ipv6 link local' => ['fe80::1', true],
			'mapped loopback' => ['::ffff:127.0.0.1', true],
			'mapped loopback hex' => ['::ffff:7f00:1', true],
			'nat64 metadata' => ['64:ff9b::a9fe:a9fe', true],
			'6to4 loopback' => ['2002:7f00:1::1', true],
			'ipv4 compatible' => ['::7f00:1', true],
			'siit' => ['::ffff:0:7f00:1', true],
			'ietf protocol' => ['192.0.0.1', true],
			'benchmarking' => ['198.18.0.1', true],
			'site local' => ['fec0::1', true],
			'invalid' => ['not-an-ip', true],
			'public v4' => ['8.8.8.8', false],
			'public v6' => ['2606:4700:4700::1111', false],
			'mapped public' => ['::ffff:8.8.8.8', false],
			'just outside cgnat' => ['100.128.0.1', false],
		];
	}

	#[\PHPUnit\Framework\Attributes\DataProvider('localIpProvider')]
	public function testIsLocalIp(string $ip, bool $expected): void
	{
		$this->assertSame($expected, Http::is_local_ip($ip));
	}

	public function testLocalAccessIsRefusedByDefault(): void
	{
		$property = new \ReflectionProperty(Http::class, 'allow_local');

		$this->assertFalse($property->getValue(new Http('https://example.com')));
		$this->assertTrue($property->getValue(new Http('https://example.com', allow_local: true)));

		$http = new Http('https://example.com');
		$http->set_allow_local(true);
		$this->assertTrue($property->getValue($http));
	}

	public function testOnlyHttpProtocolsAreAllowedByDefault(): void
	{
		$property = new \ReflectionProperty(Http::class, 'protocols');
		$http = new Http('https://example.com');

		$this->assertSame('http,https', $property->getValue($http));

		$http->set_protocols('http,https,ftp');
		$this->assertSame('http,https,ftp', $property->getValue($http));
	}
}
