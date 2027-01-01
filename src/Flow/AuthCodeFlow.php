<?php declare(strict_types = 1);

namespace Contributte\OAuth2Client\Flow;

use Contributte\OAuth2Client\Exception\Logical\InvalidArgumentException;
use Contributte\OAuth2Client\Exception\Runtime\PossibleCsrfAttackException;
use Contributte\OAuth2Client\Exception\Runtime\UserProbablyDeniedAccessException;
use Contributte\OAuth2Client\Exception\RuntimeException;
use League\OAuth2\Client\Provider\AbstractProvider;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Token\AccessToken;
use League\OAuth2\Client\Token\AccessTokenInterface;
use Nette\Http\Session;
use UnexpectedValueException;

abstract class AuthCodeFlow
{

	public const SESSION_NAMESPACE = 'contributte.oauth2client';

	protected AbstractProvider $provider;

	protected Session $session;

	public function __construct(AbstractProvider $provider, Session $session)
	{
		$this->provider = $provider;
		$this->session = $session;
	}

	/**
	 * @param string|mixed[]|null $redirectUriOrOptions
	 * @param mixed[] $options
	 */
	public function getAuthorizationUrl(string|array|null $redirectUriOrOptions = null, array $options = []): string
	{
		if (is_array($redirectUriOrOptions)) {
			$options = array_merge($options, $redirectUriOrOptions);
		} elseif (is_string($redirectUriOrOptions)) {
			$options['redirect_uri'] = $redirectUriOrOptions;
		} elseif ($redirectUriOrOptions !== null) { /** @phpstan-ignore-line */
			throw new RuntimeException('Parameter #1 redirectUriOrOptions of getAuthorizationUrl accepts only string or array.');
		}

		$session = $this->session->getSection(self::SESSION_NAMESPACE);

		$url = $this->provider->getAuthorizationUrl($options);

		$session['state'] = $this->provider->getState();
		$session['redirect_uri'] = $options['redirect_uri'] ?? null;

		return $url;
	}

	/**
	 * @param mixed[] $parameters
	 * @return AccessToken|AccessTokenInterface
	 * @throws IdentityProviderException
	 * @throws UnexpectedValueException
	 */
	public function getAccessToken(array $parameters, ?string $redirectUri = null): AccessTokenInterface
	{
		if (isset($parameters['error'])) {
			throw new UserProbablyDeniedAccessException(is_string($parameters['error']) ? $parameters['error'] : '');
		}

		if (!isset($parameters['code'])) {
			throw new InvalidArgumentException('Missing "code" parameter');
		}

		if (!isset($parameters['state'])) {
			throw new InvalidArgumentException('Missing "state" parameter');
		}

		$session = $this->session->getSection(self::SESSION_NAMESPACE);

		$state = $session['state'] ?? null;
		$redirectUri ??= $session['redirect_uri'] ?? null;

		// State is single use, drop it whatever the result is
		unset($session['state']);
		unset($session['redirect_uri']);

		// Possible CSRF attack
		if (!is_string($state) || $state === '' || !is_string($parameters['state']) || !hash_equals($state, $parameters['state'])) {
			throw new PossibleCsrfAttackException();
		}

		$options = array_filter([
			'code' => $parameters['code'],
			'redirect_uri' => $redirectUri,
		], fn ($v) => $v !== null);

		// Try to get an access token (using the authorization code grant)
		try {
			return $this->provider->getAccessToken('authorization_code', $options);
		} catch (\InvalidArgumentException $e) {
			// Response without valid access token, which is not recognized as an error by the provider (e.g. JSON with status 503)
			throw new UnexpectedValueException('Provider returned invalid response to request for access token', 0, $e);
		}
	}

	public function getProvider(): AbstractProvider
	{
		return $this->provider;
	}

}
