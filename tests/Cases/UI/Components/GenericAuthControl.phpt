<?php declare(strict_types = 1);

namespace Tests\Cases\UI\Components;

use Contributte\OAuth2Client\Exception\Logical\InvalidArgumentException;
use Contributte\OAuth2Client\Exception\Runtime\PossibleCsrfAttackException;
use Contributte\OAuth2Client\Exception\Runtime\UserProbablyDeniedAccessException;
use Contributte\OAuth2Client\Flow\AuthCodeFlow;
use Contributte\OAuth2Client\Flow\Google\GoogleAuthCodeFlow;
use Contributte\OAuth2Client\Flow\Google\GoogleProvider;
use Contributte\OAuth2Client\UI\Components\GenericAuthControl;
use Contributte\Tester\Toolkit;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as PsrRequest;
use GuzzleHttp\Psr7\Response as PsrResponse;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\GenericResourceOwner;
use League\OAuth2\Client\Token\AccessToken;
use Mockery;
use Nette\Application\AbortException;
use Nette\Application\Responses\RedirectResponse;
use Nette\Http\Request;
use Nette\Http\Session;
use Nette\Http\UrlScript;
use Tester\Assert;
use Tester\Environment;
use Tests\Fixtures\Presenter\TestPresenter;
use Tests\Fixtures\SessionSectionFactory;
use Throwable;
use UnexpectedValueException;

require_once __DIR__ . '/../../../bootstrap.php';

Environment::bypassFinals();

Toolkit::test(function (): void {
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAUthorizationUrl')
		->with(['redirect_uri' => 'https://localhost/redirect'])
		->andReturn('https://localhost/auth');

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$presenter = new TestPresenter($authControl);

	Assert::exception(function () use ($authControl): void {
		$authControl->authenticate();
	}, AbortException::class);

	/**	@var RedirectResponse $response */
	$response = $presenter->response;
	Assert::type(RedirectResponse::class, $response);
	Assert::equal('https://localhost/auth', $response->getUrl());
});

Toolkit::test(function (): void {
	$token = Mockery::mock(AccessToken::class);

	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getResourceOwner')
		->andReturn(new GenericResourceOwner([], 1));

	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->with(['code' => '123'])
		->andReturn($token);
	$flow->shouldReceive('getProvider')
		->andReturn($provider);

	$request = new Request(new UrlScript('https://localhost/redirect?code=123'));

	$events = new \ArrayObject();

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$authControl->onAuthenticated[] = function ($accessToken, $user) use ($events): void {
		$events[] = ['onAuthenticated', $accessToken, $user];
	};
	$authControl->onFailed[] = function () use ($events): void {
		$events[] = ['onFailed'];
	};
	new TestPresenter($authControl, $request);

	$user = $authControl->authorize();

	Assert::type(GenericResourceOwner::class, $user);

	Assert::count(1, $events);
	Assert::equal('onAuthenticated', $events[0][0]);
	Assert::type(AccessToken::class, $events[0][1]);
	Assert::type(GenericResourceOwner::class, $events[0][2]);
});

Toolkit::test(function (): void {
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->andThrow(new IdentityProviderException('error', 1, null));

	$request = new Request(new UrlScript('https://localhost/redirect?code=123'));

	$events = new \ArrayObject();

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$authControl->onAuthenticated[] = function ($accessToken, $user) use ($events): void {
		$events[] = ['onAuthenticated', $accessToken, $user];
	};
	$authControl->onFailed[] = function () use ($events): void {
		$events[] = ['onFailed'];
	};
	new TestPresenter($authControl, $request);

	$user = $authControl->authorize();

	Assert::null($user);

	Assert::count(1, $events);
	Assert::equal('onFailed', $events[0][0]);
});

// Denied access, invalid state and connection failure
Toolkit::test(function (): void {
	$exceptions = [
		new UserProbablyDeniedAccessException('access_denied'),
		new PossibleCsrfAttackException(),
		new ConnectException('Connection refused', new PsrRequest('POST', 'https://localhost/token')),
	];

	foreach ($exceptions as $exception) {
		$flow = Mockery::mock(AuthCodeFlow::class);
		$flow->shouldReceive('getAccessToken')
			->andThrow($exception);

		$events = new \ArrayObject();

		$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
		$authControl->onFailed[] = function (Throwable $e) use ($events): void {
			$events[] = $e;
		};
		new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect')));

		Assert::null($authControl->authorize());
		Assert::same([$exception], $events->getArrayCopy());

		// Error is not hidden without handler
		$authControl->onFailed = [];
		Assert::exception(static fn (): mixed => $authControl->authorize(), $exception::class);
	}
});

// Exception thrown by handler of successful authentication is not a failed authentication
Toolkit::test(function (): void {
	$provider = Mockery::mock(AbstractProvider::class);
	$provider->shouldReceive('getResourceOwner')
		->andReturn(new GenericResourceOwner([], 'id'));
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->andReturn(new AccessToken(['access_token' => 'token']));
	$flow->shouldReceive('getProvider')
		->andReturn($provider);

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$authControl->onAuthenticated[] = function (): void {
		throw new ConnectException('Connection refused', new PsrRequest('GET', 'https://localhost/api'));
	};
	$authControl->onFailed[] = function (): void {
		Assert::fail('Authentication has not failed');
	};
	new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect')));

	Assert::exception(static fn (): mixed => $authControl->authorize(), ConnectException::class, 'Connection refused');
});

// Handler without parameters and with an optional one
Toolkit::test(function (): void {
	$exception = new UserProbablyDeniedAccessException('access_denied');
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->andThrow($exception);

	$events = new \ArrayObject();

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$authControl->onFailed[] = function () use ($events): void {
		$events[] = 'without parameters';
	};
	$authControl->onFailed[] = function (?Throwable $e = null) use ($events): void {
		$events[] = $e;
	};
	new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect?error=access_denied')));

	Assert::null($authControl->authorize());
	Assert::same(['without parameters', $exception], $events->getArrayCopy());
});

// Error of the provider is hidden without handler, as before
Toolkit::test(function (): void {
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->andThrow(new IdentityProviderException('invalid_grant', 400, null));

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect?code=123')));

	Assert::null($authControl->authorize());
});

// Request for the user fails
Toolkit::test(function (): void {
	$exceptions = [
		new IdentityProviderException('invalid_token', 401, null),
		new ConnectException('Connection refused', new PsrRequest('GET', 'https://localhost/user')),
	];

	foreach ($exceptions as $exception) {
		$provider = Mockery::mock(AbstractProvider::class);
		$provider->shouldReceive('getResourceOwner')
			->andThrow($exception);
		$flow = Mockery::mock(AuthCodeFlow::class);
		$flow->shouldReceive('getAccessToken')
			->andReturn(new AccessToken(['access_token' => 'token']));
		$flow->shouldReceive('getProvider')
			->andReturn($provider);

		$events = new \ArrayObject();

		$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
		$authControl->onAuthenticated[] = function (): void {
			Assert::fail('User is not authenticated');
		};
		$authControl->onFailed[] = function (Throwable $e) use ($events): void {
			$events[] = $e;
		};
		new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect?code=123')));

		Assert::null($authControl->authorize());
		Assert::same([$exception], $events->getArrayCopy());
	}
});

// Other exceptions (e.g. missing parameters) are not handled
Toolkit::test(function (): void {
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->andThrow(new InvalidArgumentException('Missing "code" parameter'));

	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$authControl->onFailed[] = function (): void {
		Assert::fail('Authentication has not failed');
	};
	new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect')));

	Assert::exception(static fn (): mixed => $authControl->authorize(), InvalidArgumentException::class, 'Missing "code" parameter');
});

// Exception thrown by handler of failed authentication
Toolkit::test(function (): void {
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->once()
		->andThrow(new UserProbablyDeniedAccessException('access_denied'));

	$events = new \ArrayObject();
	$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
	$authControl->onFailed[] = function () use ($events): void {
		$events[] = 'onFailed';

		throw new ConnectException('Connection refused', new PsrRequest('GET', 'https://localhost/api'));
	};
	new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect?error=access_denied')));

	Assert::exception(static fn (): mixed => $authControl->authorize(), ConnectException::class, 'Connection refused');
	Assert::same(['onFailed'], $events->getArrayCopy());
});

// Subclass overriding authenticationFailed()
Toolkit::test(function (): void {
	$flow = Mockery::mock(AuthCodeFlow::class);
	$flow->shouldReceive('getAccessToken')
		->andThrow(new IdentityProviderException('invalid_grant', 400, null));

	$authControl = new class ($flow, 'https://localhost/redirect') extends GenericAuthControl {

		public int $failures = 0;

		protected function authenticationFailed(): void
		{
			$this->failures++;

			parent::authenticationFailed();
		}

	};
	$events = new \ArrayObject();
	$authControl->onFailed[] = function (Throwable $e) use ($events): void {
		$events[] = $e->getMessage();
	};
	new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect?code=123')));

	Assert::null($authControl->authorize());
	Assert::same(1, $authControl->failures);
	Assert::same(['invalid_grant'], $events->getArrayCopy());
});

// Provider is not available and returns an error page or JSON without access token
Toolkit::test(function (): void {
	$responses = [
		[500, 'text/html', '<h1>Internal Server Error</h1>'],
		[503, 'text/html', '<h1>Service Unavailable</h1>'],
		[503, 'application/json', '{"message":"Service Unavailable"}'],
		[200, 'application/json', '{}'],
	];

	foreach ($responses as [$code, $contentType, $body]) {
		$httpClient = Mockery::mock(ClientInterface::class);
		$httpClient->shouldReceive('send')
			->andReturnUsing(static fn (): PsrResponse => new PsrResponse($code, ['Content-Type' => $contentType], $body));
		$session = Mockery::mock(Session::class);
		$session->shouldReceive('getSection')
			->andReturn(SessionSectionFactory::create('bar'));
		$flow = new GoogleAuthCodeFlow(new GoogleProvider([], ['httpClient' => $httpClient]), $session);

		$events = new \ArrayObject();

		$authControl = new GenericAuthControl($flow, 'https://localhost/redirect');
		$authControl->onFailed[] = function (Throwable $e) use ($events): void {
			$events[] = $e;
		};
		new TestPresenter($authControl, new Request(new UrlScript('https://localhost/redirect?code=foo&state=bar')));

		Assert::null($authControl->authorize());
		Assert::count(1, $events);
		Assert::type(UnexpectedValueException::class, $events[0]);

		// Error is not hidden without handler
		$authControl->onFailed = [];
		Assert::exception(static fn (): mixed => $authControl->authorize(), UnexpectedValueException::class);
	}
});
