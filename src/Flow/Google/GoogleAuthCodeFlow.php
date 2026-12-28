<?php declare(strict_types = 1);

namespace Contributte\OAuth2Client\Flow\Google;

use Contributte\OAuth2Client\Flow\AuthCodeFlow;
use Nette\Http\Session;

/**
 * @method GoogleProvider getProvider()
 */
class GoogleAuthCodeFlow extends AuthCodeFlow
{

	public function __construct(GoogleProvider $provider, Session $session)
	{
		parent::__construct($provider, $session);
	}

}
