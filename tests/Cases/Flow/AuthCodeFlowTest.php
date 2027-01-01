<?php declare(strict_types = 1);

namespace Tests\Cases\Flow;

use Contributte\OAuth2Client\Exception\Logical\InvalidArgumentException;
use Contributte\OAuth2Client\Exception\Runtime\PossibleCsrfAttackException;
use Contributte\OAuth2Client\Exception\Runtime\UserProbablyDeniedAccessException;
use Contributte\Tester\Toolkit;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Token\AccessTokenInterface;
use Mockery;
use Nette\Http\Session;
use Nette\Http\SessionSection;
use Tester\Assert;
use Tests\Fixtures\Flow\TestAuthCodeFlow;
use Tests\Fixtures\Provider\TestProvider;
use Tests\Fixtures\SessionSectionFactory;

require_once __DIR__ . '/../../bootstrap.php';

Toolkit::test(function (): void {
	Assert::exception(function (): void {
		$session = Mockery::mock(Session::class);
		$flow = new TestAuthCodeFlow(new TestProvider(), $session);

		$flow->getAccessToken([]);
	}, InvalidArgumentException::class, 'Missing "code" parameter');
});

Toolkit::test(function (): void {
	Assert::exception(function (): void {
		$session = Mockery::mock(Session::class);
		$flow = new TestAuthCodeFlow(new TestProvider(), $session);

		$flow->getAccessToken(['code' => 'foo']);
		$flow->getAccessToken([]);
	}, InvalidArgumentException::class, 'Missing "state" parameter');
});

Toolkit::test(function (): void {
	Assert::exception(function (): void {
		$sessionSection = Mockery::mock(SessionSection::class);
		$sessionSection->shouldReceive('offsetExists')
			->andReturn(true);
		$sessionSection->shouldReceive('offsetGet')
			->andReturn('baz');
		$sessionSection->shouldReceive('offsetUnset');

		$session = Mockery::mock(Session::class);
		$session->shouldReceive('getSection')
			->andReturn($sessionSection);

		$flow = new TestAuthCodeFlow(new TestProvider(), $session);

		$flow->getAccessToken(['code' => 'foo', 'state' => 'bar']);
	}, PossibleCsrfAttackException::class);
});

Toolkit::test(function (): void {
	$token = Mockery::mock(AccessTokenInterface::class);

	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAccessToken')
		->with('authorization_code', ['code' => 'foo'])
		->andReturn($token);

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetExists')
		->with('state')
		->andReturn(true);
	$sessionSection->shouldReceive('offsetExists')
		->with('redirect_uri')
		->andReturn(false);
	$sessionSection->shouldReceive('offsetGet')
		->with('state')
		->andReturn('bar');
	$sessionSection->shouldReceive('offsetUnset');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same($token, $flow->getAccessToken(['code' => 'foo', 'state' => 'bar']));
});

Toolkit::test(function (): void {
	$token = Mockery::mock(AccessTokenInterface::class);

	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAccessToken')
		->with('authorization_code', ['code' => 'foo', 'redirect_uri' => 'https://localhost/redirect'])
		->andReturn($token);

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetExists')
		->with('state')
		->andReturn(true);
	$sessionSection->shouldReceive('offsetExists')
		->with('redirect_uri')
		->andReturn(true);
	$sessionSection->shouldReceive('offsetGet')
		->with('state')
		->andReturn('bar');
	$sessionSection->shouldReceive('offsetUnset');
	$sessionSection->shouldReceive('offsetGet')
		->with('redirect_uri')
		->andReturn('https://localhost/redirect');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same($token, $flow->getAccessToken(['code' => 'foo', 'state' => 'bar']));
});

Toolkit::test(function (): void {
	$token = Mockery::mock(AccessTokenInterface::class);

	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAccessToken')
		->with('authorization_code', ['code' => 'foo', 'redirect_uri' => 'https://localhost/redirect_explicit'])
		->andReturn($token);

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetExists')
		->with('state')
		->andReturn(true);
	$sessionSection->shouldReceive('offsetExists')
		->with('redirect_uri')
		->andReturn(true);
	$sessionSection->shouldReceive('offsetGet')
		->with('state')
		->andReturn('bar');
	$sessionSection->shouldReceive('offsetUnset');
	$sessionSection->shouldReceive('offsetGet')
		->with('redirect_uri')
		->andReturn('https://localhost/redirect');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same($token, $flow->getAccessToken(['code' => 'foo', 'state' => 'bar'], 'https://localhost/redirect_explicit'));
});

Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAuthorizationUrl')
		->with([])
		->andReturn('foo');
	$provider->shouldReceive('getState');

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetSet');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same('foo', $flow->getAuthorizationUrl());
});

Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAuthorizationUrl')
		->with(['redirect_uri' => 'https://localhost/redirect_uri'])
		->andReturn('foo');
	$provider->shouldReceive('getState');

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetSet');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same('foo', $flow->getAuthorizationUrl(['redirect_uri' => 'https://localhost/redirect_uri']));
});

Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAuthorizationUrl')
		->with(['redirect_uri' => 'https://localhost/redirect_uri'])
		->andReturn('foo');
	$provider->shouldReceive('getState');

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetSet');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same('foo', $flow->getAuthorizationUrl('https://localhost/redirect_uri'));
});

Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAuthorizationUrl')
		->with(['state' => 'myState', 'redirect_uri' => 'https://localhost/redirect_uri'])
		->andReturn('foo');
	$provider->shouldReceive('getState');

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetSet');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::same('foo', $flow->getAuthorizationUrl('https://localhost/redirect_uri', ['state' => 'myState']));
});

// Provider returned an error, the other parameters are not checked
Toolkit::test(function (): void {
	$session = Mockery::mock(Session::class);
	$session->shouldNotReceive('getSection');
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldNotReceive('getAccessToken');
	$flow = new TestAuthCodeFlow($provider, $session);

	foreach ([[], ['state' => 'bar'], ['code' => 'foo', 'state' => 'bar']] as $parameters) {
		Assert::exception(function () use ($flow, $parameters): void {
			$flow->getAccessToken(['error' => 'access_denied'] + $parameters);
		}, UserProbablyDeniedAccessException::class, 'access_denied');
	}

	// Parameter without value is not an error
	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['error' => null]);
	}, InvalidArgumentException::class, 'Missing "code" parameter');
});

// Provider returned an error which is not a string
Toolkit::test(function (): void {
	$flow = new TestAuthCodeFlow(new TestProvider(), Mockery::mock(Session::class));

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['error' => ['foo']]);
	}, UserProbablyDeniedAccessException::class, '');
});

// State which is not a string does not match the stored one
Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldNotReceive('getAccessToken');
	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn(SessionSectionFactory::create('bar'));
	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['code' => 'foo', 'state' => ['bar']]);
	}, PossibleCsrfAttackException::class);
});

// No stored state (new or expired session)
Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldNotReceive('getAccessToken');

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetExists')
		->andReturn(false);
	$sessionSection->shouldReceive('offsetUnset');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['code' => 'foo', 'state' => 'bar']);
	}, PossibleCsrfAttackException::class);
});

// Stored state is single use
Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getAccessToken')
		->andReturn(Mockery::mock(AccessTokenInterface::class));

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetExists')
		->andReturn(true);
	$sessionSection->shouldReceive('offsetGet')
		->andReturn('bar');
	$sessionSection->shouldReceive('offsetUnset')
		->with('state')
		->once();
	$sessionSection->shouldReceive('offsetUnset')
		->with('redirect_uri')
		->once();

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new TestAuthCodeFlow($provider, $session);
	$flow->getAccessToken(['code' => 'foo', 'state' => 'bar']);

	Mockery::close();
});
