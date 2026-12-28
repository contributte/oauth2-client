<?php declare(strict_types = 1);

namespace Tests\Cases\Flow\Google;

use Contributte\OAuth2Client\Exception\Logical\InvalidArgumentException;
use Contributte\OAuth2Client\Exception\Runtime\PossibleCsrfAttackException;
use Contributte\OAuth2Client\Exception\Runtime\UserProbablyDeniedAccessException;
use Contributte\OAuth2Client\Flow\Google\GoogleAuthCodeFlow;
use Contributte\OAuth2Client\Flow\Google\GoogleProvider;
use Contributte\Tester\Toolkit;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Nette\Http\Session;
use Nette\Http\SessionSection;
use Tester\Assert;
use Tests\Fixtures\SessionSectionFactory;

require_once __DIR__ . '/../../../bootstrap.php';

Toolkit::test(function (): void {
	$provider = new GoogleProvider([
		'clientId' => 'foo',
		'clientSecret' => 'bar',
	]);

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetSet');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new GoogleAuthCodeFlow($provider, $session);

	Assert::same(
		'https://accounts.google.com/o/oauth2/v2/auth?state=myState&redirect_uri=https%3A%2F%2Flocalhost%2Fredirect_uri' .
		'&scope=openid%20email%20profile&response_type=code&client_id=foo',
		$flow->getAuthorizationUrl('https://localhost/redirect_uri', ['state' => 'myState'])
	);
});

// Provider returned an error
Toolkit::test(function (): void {
	$flow = new GoogleAuthCodeFlow(new GoogleProvider([]), Mockery::mock(Session::class));

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['error' => 'access_denied', 'state' => 'foo']);
	}, UserProbablyDeniedAccessException::class, 'access_denied');
});

// Parameters without an error are still checked
Toolkit::test(function (): void {
	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn(SessionSectionFactory::create('bar'));
	$flow = new GoogleAuthCodeFlow(new GoogleProvider([]), $session);

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['state' => 'bar']);
	}, InvalidArgumentException::class, 'Missing "code" parameter');

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['code' => 'foo', 'state' => 'baz']);
	}, PossibleCsrfAttackException::class);
});

// Access token is returned
Toolkit::test(function (): void {
	$httpClient = Mockery::mock(ClientInterface::class);
	$httpClient->shouldReceive('send')
		->once()
		->andReturn(new Response(200, ['Content-Type' => 'application/json'], '{"access_token": "token", "token_type": "Bearer"}'));

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn(SessionSectionFactory::create('bar'));
	$flow = new GoogleAuthCodeFlow(new GoogleProvider([], ['httpClient' => $httpClient]), $session);

	Assert::same('token', $flow->getAccessToken(['code' => 'foo', 'state' => 'bar'])->getToken());
	Mockery::close();
});
