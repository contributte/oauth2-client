<?php declare(strict_types = 1);

namespace Contributte\OAuth2Client\Flow\Gitlab;

use Contributte\OAuth2Client\Flow\AuthCodeFlow;
use Nette\Http\Session;

/**
 * @method GitlabProvider getProvider()
 */
class GitlabAuthCodeFlow extends AuthCodeFlow
{

	public function __construct(GitlabProvider $provider, Session $session)
	{
		parent::__construct($provider, $session);
	}

}
