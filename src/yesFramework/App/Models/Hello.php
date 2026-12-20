<?php

declare(strict_types=1);

namespace yesFramework\App\Models;

class Hello
{

	/**
	 * Returns plain text. Models return data, not HTML: the view adds markup and escapes it with e().
	 */
	public static function hello_user(string $your_name): string
	{
		return 'Hello ' . $your_name . '. I hope you liked this framework. All the best!';
	}
}
