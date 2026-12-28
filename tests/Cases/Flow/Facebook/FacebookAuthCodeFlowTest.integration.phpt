<?php declare(strict_types = 1);

namespace Tests\Cases\Flow\Facebook;

use Contributte\OAuth2Client\Exception\Logical\InvalidArgumentException;
use Contributte\OAuth2Client\Exception\Runtime\PossibleCsrfAttackException;
use Contributte\OAuth2Client\Exception\Runtime\UserProbablyDeniedAccessException;
use Contributte\OAuth2Client\Flow\Facebook\FacebookAuthCodeFlow;
use Contributte\OAuth2Client\Flow\Facebook\FacebookProvider;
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
	$provider = new FacebookProvider([
		'clientId' => 'foo',
		'clientSecret' => 'bar',
		'graphApiVersion' => 'v3.2',
	]);

	$sessionSection = Mockery::mock(SessionSection::class);
	$sessionSection->shouldReceive('offsetSet');

	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn($sessionSection);

	$flow = new FacebookAuthCodeFlow($provider, $session);

	Assert::same(
		'https://www.facebook.com/v3.2/dialog/oauth?state=myState&redirect_uri=https%3A%2F%2Flocalhost%2Fredirect_uri' .
		'&scope=public_profile%2Cemail&response_type=code&approval_prompt=auto&client_id=foo',
		$flow->getAuthorizationUrl('https://localhost/redirect_uri', ['state' => 'myState'])
	);
});

// Provider returned an error
Toolkit::test(function (): void {
	$flow = new FacebookAuthCodeFlow(new FacebookProvider(['graphApiVersion' => 'v3.2']), Mockery::mock(Session::class));

	Assert::exception(function () use ($flow): void {
		$flow->getAccessToken(['error' => 'access_denied', 'state' => 'foo']);
	}, UserProbablyDeniedAccessException::class, 'access_denied');
});

// Parameters without an error are still checked
Toolkit::test(function (): void {
	$session = Mockery::mock(Session::class);
	$session->shouldReceive('getSection')
		->andReturn(SessionSectionFactory::create('bar'));
	$flow = new FacebookAuthCodeFlow(new FacebookProvider(['graphApiVersion' => 'v3.2']), $session);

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
	$flow = new FacebookAuthCodeFlow(new FacebookProvider(['graphApiVersion' => 'v3.2'], ['httpClient' => $httpClient]), $session);

	Assert::same('token', $flow->getAccessToken(['code' => 'foo', 'state' => 'bar'])->getToken());
	Mockery::close();
});
