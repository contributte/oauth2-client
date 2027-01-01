<?php declare(strict_types = 1);

namespace Contributte\OAuth2Client\UI\Components;

use Contributte\OAuth2Client\Exception\Runtime\CannotAuthenticateUserException;
use Contributte\OAuth2Client\Flow\AuthCodeFlow;
use GuzzleHttp\Exception\GuzzleException;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
use League\OAuth2\Client\Provider\ResourceOwnerInterface;
use League\OAuth2\Client\Token\AccessToken;
use Nette\Application\UI\Control;
use Nette\Bridges\ApplicationLatte\Template;
use Throwable;
use UnexpectedValueException;

class GenericAuthControl extends Control
{

	/** @var array<callable> */
	public array $onAuthenticated = [];

	/** @var array<callable(Throwable|null): void> */
	public array $onFailed = [];

	private AuthCodeFlow $authCodeFlow;

	private ?string $redirectUri = null;

	private ?string $templatePath = null;

	private ?Throwable $failure = null;

	public function __construct(AuthCodeFlow $authCodeFlow, ?string $redirectUri = null)
	{
		$this->authCodeFlow = $authCodeFlow;
		$this->redirectUri = $redirectUri;
	}

	public function setTemplate(string $templatePath): void
	{
		$this->templatePath = $templatePath;
	}

	public function handleAuthenticate(): void
	{
		$this->authenticate();
	}

	public function authenticate(): void
	{
		$this->getPresenter()->redirectUrl(
			$this->authCodeFlow->getAuthorizationUrl(['redirect_uri' => $this->redirectUri])
		);
	}

	public function authorize(): ?ResourceOwnerInterface
	{
		try {
			$accessToken = $this->authCodeFlow->getAccessToken($this->getPresenter()->getHttpRequest()->getQuery());
			if (!$accessToken instanceof AccessToken) {
				throw new UnexpectedValueException();
			}

			$user = $this->authCodeFlow->getProvider()->getResourceOwner($accessToken);
		} catch (IdentityProviderException | CannotAuthenticateUserException | GuzzleException | UnexpectedValueException $e) {
			// Do not hide the error, if nobody handles it
			if ($this->onFailed === [] && !$e instanceof IdentityProviderException) {
				throw $e;
			}

			$this->failure = $e;
			$this->authenticationFailed();

			return null;
		}

		$this->authenticationSucceed($accessToken, $user);

		return $user;
	}

	public function render(): void
	{
		$template = $this->getTemplate();
		if (!$template instanceof Template) {
			throw new UnexpectedValueException();
		}

		$template->render($this->templatePath ?? __DIR__ . '/GenericAuthControl.latte');
	}

	protected function authenticationFailed(): void
	{
		$this->onFailed($this->failure);
	}

	protected function authenticationSucceed(AccessToken $accessToken, ResourceOwnerInterface $user): void
	{
		$this->onAuthenticated($accessToken, $user);
	}

}
