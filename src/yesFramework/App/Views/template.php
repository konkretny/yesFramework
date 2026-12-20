<!DOCTYPE html>
<html lang="en">

<head>
	<meta charset="utf-8" />
	<meta name="Author" content="Marcin Romanowicz" />
	<link rel="stylesheet" href="css/style.css" type="text/css" />
	<title><?= e(NAME) ?></title>
</head>

<body>
	<header>
		<div id="header"><img id="logo" src="img/logo-yesframework.png" /><br /><?= e($header) ?></div>
	</header>
	<main>
		<?php /* $body_content is HTML already rendered by the content view, so it is not escaped again */ ?>
		<?= $body_content ?>
	</main>
	<footer>
		<div id="footer"><?= e($footer) ?></div>
	</footer>
</body>

</html>
