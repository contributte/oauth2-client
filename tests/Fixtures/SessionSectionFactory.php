<?php declare(strict_types = 1);

namespace Tests\Fixtures;

use Mockery;
use Nette\Http\SessionSection;

final class SessionSectionFactory
{

	public static function create(string $state): SessionSection
	{
		$sessionSection = Mockery::mock(SessionSection::class);
		$sessionSection->shouldReceive('offsetExists')
			->andReturnUsing(static fn (string $name): bool => $name === 'state');
		$sessionSection->shouldReceive('offsetGet')
			->with('state')
			->andReturn($state);
		$sessionSection->shouldReceive('offsetUnset');

		return $sessionSection;
	}

}
