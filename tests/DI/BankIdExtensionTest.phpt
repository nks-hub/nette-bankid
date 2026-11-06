<?php

declare(strict_types=1);

namespace NksHub\NetteBankId\Tests\DI;

use Nette\Bootstrap\Configurator;
use NksHub\NetteBankId\DI\BankIdExtension;
use NksHub\NetteBankId\OAuth2\BankIdProvider;
use Tester\Assert;

require __DIR__ . '/../bootstrap.php';

$temp = tempDir();
$configurator = new Configurator();
$configurator->setTempDirectory($temp);
$configurator->setDebugMode(false);
$configurator->addConfig([
	'extensions' => ['bankid' => BankIdExtension::class],
	'session' => ['savePath' => $temp],
	'bankid' => [
		'clientId' => 'client',
		'clientSecret' => 'secret',
		'redirectUri' => 'https://app.example.com/callback',
		'sandbox' => true,
	],
]);

$provider = $configurator->createContainer()->getByType(BankIdProvider::class);
parse_str((string) parse_url($provider->getAuthorizationUrl(), PHP_URL_QUERY), $query);

Assert::same('openid profile.name profile.email profile.birthdate profile.phonenumber', $query['scope']);

// The session was autowired: the verifier is stored for the callback request.
$property = new \ReflectionProperty($provider, 'session');
$property->setAccessible(true);
Assert::notNull($property->getValue($provider));
Assert::true(isset($property->getValue($provider)->pkceCode));
