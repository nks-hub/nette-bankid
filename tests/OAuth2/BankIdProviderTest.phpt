<?php

declare(strict_types=1);

namespace NksHub\NetteBankId\Tests\OAuth2;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;
use League\OAuth2\Client\Provider\GenericProvider;
use Nette\Http\Request;
use Nette\Http\Response as HttpResponse;
use Nette\Http\Session;
use Nette\Http\UrlScript;
use NksHub\NetteBankId\Exceptions\VerificationFailedException;
use NksHub\NetteBankId\OAuth2\BankIdProvider;
use Tester\Assert;
use Tester\TestCase;

require __DIR__ . '/../bootstrap.php';

/** @testCase */
final class BankIdProviderTest extends TestCase
{
	private const NONCE = 'expected-nonce';

	private Session $session;

	/** @var array<int, array{request: \Psr\Http\Message\RequestInterface}> */
	private array $history = [];

	protected function setUp(): void
	{
		$this->session = new Session(new Request(new UrlScript('https://app.example.com/')), new HttpResponse());
		$this->session->setOptions(['savePath' => tempDir()]);
		$this->session->start();
		$this->history = [];
	}

	protected function tearDown(): void
	{
		if ($this->session->isStarted()) {
			$this->session->close();
		}
	}

	public function testScopeIsSeparatedBySpace(): void
	{
		$query = $this->query($this->provider()->getAuthorizationUrl());

		Assert::same('openid profile.name profile.email profile.birthdate profile.phonenumber', $query['scope']);
		Assert::same('S256', $query['code_challenge_method']);
	}

	public function testPkceVerifierSurvivesTheCallbackRequest(): void
	{
		$url = $this->provider()->getAuthorizationUrl();
		$challenge = $this->query($url)['code_challenge'];

		// Callback: a fresh provider instance that shares only the session.
		$callback = $this->provider([$this->tokenResponse(self::NONCE)]);
		$callback->getAccessToken('auth-code');

		parse_str((string) $this->history[0]['request']->getBody(), $body);
		Assert::same('auth-code', $body['code']);
		Assert::true(isset($body['code_verifier']));
		Assert::same($challenge, rtrim(strtr(base64_encode(hash('sha256', $body['code_verifier'], true)), '+/', '-_'), '='));
	}

	public function testPkceVerifierIsUsedOnlyOnce(): void
	{
		$this->provider()->getAuthorizationUrl();

		$this->provider([$this->tokenResponse(self::NONCE)])->getAccessToken('c1');
		$this->provider([$this->tokenResponse(self::NONCE)])->getAccessToken('c2');

		parse_str((string) $this->history[1]['request']->getBody(), $second);
		Assert::false(isset($second['code_verifier']));
	}

	public function testNonceIsVerifiedFromIdToken(): void
	{
		$result = $this->provider([$this->tokenResponse(self::NONCE), $this->userinfoResponse()])
			->authenticate('c', 'state', 'state', self::NONCE);

		Assert::same('user-sub', $result['user']['sub']);
	}

	public function testNonceMismatchInIdTokenIsRejected(): void
	{
		$provider = $this->provider([$this->tokenResponse('other-nonce'), $this->userinfoResponse()]);

		Assert::exception(
			fn() => $provider->authenticate('c', 'state', 'state', self::NONCE),
			VerificationFailedException::class,
			'Nonce mismatch%a%',
		);
	}

	public function testNonceInUserinfoOnlyIsNotAccepted(): void
	{
		$provider = $this->provider([
			$this->tokenResponse(null),
			new Response(200, [], (string) json_encode(['sub' => 'user-sub', 'nonce' => self::NONCE])),
		]);

		Assert::exception(
			fn() => $provider->authenticate('c', 'state', 'state', self::NONCE),
			VerificationFailedException::class,
			'ID token missing%a%',
		);
	}

	public function testForeignStateIsRejectedBeforeAnyRequest(): void
	{
		$provider = $this->provider([$this->tokenResponse(self::NONCE)]);

		Assert::exception(
			fn() => $provider->authenticate('c', 'forged', 'state', self::NONCE),
			VerificationFailedException::class,
			'State token mismatch%a%',
		);
		Assert::count(0, $this->history);
	}

	/**
	 * @param list<Response>|null $responses queued answers of the mocked HTTP layer; null keeps the real provider
	 */
	private function provider(?array $responses = null): BankIdProvider
	{
		$provider = new BankIdProvider(
			'client', 'secret', 'https://app.example.com/callback',
			BankIdProvider::CZ_SANDBOX_AUTHORIZE_URL, BankIdProvider::CZ_SANDBOX_TOKEN_URL, BankIdProvider::CZ_SANDBOX_USERINFO_URL,
			true, false, null, $this->session,
		);

		if ($responses === null) {
			return $provider;
		}

		$stack = HandlerStack::create(new MockHandler($responses));
		$stack->push(Middleware::history($this->history));
		$property = new \ReflectionProperty($provider, 'provider');
		$property->setAccessible(true);
		$property->setValue($provider, new GenericProvider(
			[
				'clientId' => 'client',
				'clientSecret' => 'secret',
				'redirectUri' => 'https://app.example.com/callback',
				'urlAuthorize' => BankIdProvider::CZ_SANDBOX_AUTHORIZE_URL,
				'urlAccessToken' => BankIdProvider::CZ_SANDBOX_TOKEN_URL,
				'urlResourceOwnerDetails' => BankIdProvider::CZ_SANDBOX_USERINFO_URL,
				'scopes' => BankIdProvider::DEFAULT_SCOPES,
				'scopeSeparator' => ' ',
				'pkceMethod' => 'S256',
			],
			['httpClient' => new Client(['handler' => $stack])],
		));

		return $provider;
	}

	private function tokenResponse(?string $nonce): Response
	{
		$body = ['access_token' => 'at', 'token_type' => 'Bearer', 'expires_in' => 3600];
		if ($nonce !== null) {
			$b64 = fn(array $data): string => rtrim(strtr(base64_encode((string) json_encode($data)), '+/', '-_'), '=');
			$body['id_token'] = $b64(['alg' => 'none']) . '.' . $b64(['sub' => 'user-sub', 'nonce' => $nonce]) . '.unsigned';
		}

		return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode($body));
	}

	private function userinfoResponse(): Response
	{
		return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['sub' => 'user-sub', 'name' => 'Test User']));
	}

	/** @return array<string, string> */
	private function query(string $url): array
	{
		parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
		return $query;
	}
}

(new BankIdProviderTest)->run();
